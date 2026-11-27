<?php

namespace App\Http\Controllers;

use App\Mail\BookingConfirmedMail;
use App\Models\Booking;
use App\Models\Enquiry;
use App\Models\RoomTariff;
use App\Services\BookingWorkflow;
use App\Services\WhatsApp\BookingNotifications;
use App\Services\WhatsApp\PhoneNumber;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Throwable;

class AdminController extends Controller
{
    public function index(): View
    {
        $enquiries = Enquiry::query()->with('bookings')->latest()->get()->toBase();
        $allBookings = Booking::query()->latest()->get();
        $manualBookings = $allBookings->whereNull('enquiry_id');
        $bookings = $allBookings->take(8);
        $roomTariffs = RoomTariff::query()
            ->orderByDesc('is_active')
            ->orderByDesc('starts_on')
            ->get();
        $adminRows = $enquiries
            ->map(function (Enquiry $enquiry): array {
                $latestBooking = $enquiry->bookings->sortByDesc('id')->first();

                return [
                    'kind' => 'enquiry',
                    'id' => $enquiry->id,
                    'record_key' => 'enquiry-'.$enquiry->id,
                    'customer_name' => $enquiry->customer_name,
                    'email' => $enquiry->email,
                    'service' => $latestBooking
                        ? $this->serviceSummary($latestBooking->services ?: [])
                        : $enquiry->service,
                    'type' => $latestBooking ? 'Booking From Enquiry' : ($enquiry->enquiry_type ?: 'General Enquiry'),
                    'phone' => $enquiry->phone,
                    'status' => $latestBooking?->status ?? $enquiry->status,
                    'created_at' => $enquiry->created_at,
                ];
            })
            ->merge($manualBookings->map(fn (Booking $booking): array => [
                'kind' => 'booking',
                'id' => $booking->id,
                'record_key' => 'booking-'.$booking->id,
                'customer_name' => $booking->customer_name,
                'email' => $booking->email,
                'service' => $this->serviceSummary($booking->services ?: []),
                'type' => 'Manual Booking',
                'phone' => $booking->phone,
                'status' => $booking->status,
                'created_at' => $booking->created_at,
            ]))
            ->sortByDesc('created_at')
            ->values();
        $recordPayloads = $enquiries
            ->mapWithKeys(function (Enquiry $enquiry): array {
                $latestBooking = $enquiry->bookings->sortByDesc('id')->first();

                return [
                    'enquiry-'.$enquiry->id => [
                        'kind' => $latestBooking ? 'booked-enquiry' : 'enquiry',
                        'id' => $enquiry->id,
                        'bookingId' => $latestBooking?->id,
                        'paymentStatus' => $latestBooking?->payment_status,
                        'originalMessage' => $enquiry->message,
                        'originalDetails' => $enquiry->details ?: [],
                        'customer' => $enquiry->customer_name,
                        'phone' => $enquiry->phone,
                        'email' => $enquiry->email ?: 'No email shared',
                        'service' => $latestBooking ? $this->serviceSummary($latestBooking->services ?: []) : $enquiry->service,
                        'type' => $latestBooking ? 'Booking From Enquiry' : ($enquiry->enquiry_type ?: 'General Enquiry'),
                        'guests' => $latestBooking ? $this->bookingGuestSummary($latestBooking) : ($enquiry->guests ?: 'Not shared'),
                        'preferredDate' => $latestBooking ? $this->bookingDateSummary($latestBooking) : (optional($enquiry->preferred_date)->format('Y-m-d') ?: 'Not shared'),
                        'created' => $enquiry->created_at->format('d M Y'),
                        'message' => $latestBooking ? $this->bookingSummary($latestBooking) : ($enquiry->message ?: 'No message shared.'),
                        'status' => $latestBooking?->status ?? $enquiry->status,
                        'nextFollowUp' => optional($enquiry->next_follow_up)->format('Y-m-d'),
                        'adminNotes' => $latestBooking?->admin_notes ?? $enquiry->admin_notes,
                        'details' => $latestBooking
                            ? [
                                ...($latestBooking->details ?: []),
                                'selected_services' => $latestBooking->services ?: [],
                                'estimated_total' => $latestBooking->total_amount,
                                'estimated_advance' => $latestBooking->advance_amount,
                            ]
                            : ($enquiry->details ?: []),
                    ],
                ];
            })
            ->merge($manualBookings->mapWithKeys(fn (Booking $booking): array => [
                'booking-'.$booking->id => [
                    'kind' => 'booking',
                    'id' => $booking->id,
                    'bookingId' => $booking->id,
                    'paymentStatus' => $booking->payment_status,
                    'customer' => $booking->customer_name,
                    'phone' => $booking->phone,
                    'email' => $booking->email ?: 'No email saved',
                    'service' => $this->serviceSummary($booking->services ?: []),
                    'type' => 'Manual Booking',
                    'guests' => $this->bookingGuestSummary($booking),
                    'preferredDate' => $this->bookingDateSummary($booking),
                    'created' => $booking->created_at->format('d M Y'),
                    'message' => $this->bookingSummary($booking),
                    'status' => $booking->status,
                    'nextFollowUp' => null,
                    'adminNotes' => $booking->admin_notes,
                    'details' => [
                        ...($booking->details ?: []),
                        'selected_services' => $booking->services ?: [],
                        'estimated_total' => $booking->total_amount,
                        'estimated_advance' => $booking->advance_amount,
                    ],
                ],
            ]));

        return view('admin', [
            'enquiries' => $enquiries,
            'bookings' => $bookings,
            'roomTariffs' => $roomTariffs,
            'adminRows' => $adminRows,
            'recordPayloads' => $recordPayloads,
            'stats' => [
                'new' => Enquiry::query()->where('status', 'New')->count(),
                'contacted' => Enquiry::query()->where('status', 'Contacted')->count(),
                'discussion' => Enquiry::query()->where('status', 'In Discussion')->count(),
                'booked' => Booking::query()->where('status', 'Confirmed')->count(),
            ],
        ]);
    }

    public function updateEnquiry(Request $request, Enquiry $enquiry): RedirectResponse
    {
        $validated = $request->validate([
            'status' => ['required', Rule::in(['New', 'Contacted', 'In Discussion', 'Closed'])],
            'next_follow_up' => ['nullable', 'date'],
            'admin_notes' => ['nullable', 'string', 'max:2000'],
        ]);

        if ($enquiry->bookings()->exists()) {
            return back()->withErrors(['status' => 'This enquiry has a booking. Update its booking status instead.']);
        }

        $enquiry->update($validated);

        return back()->with('success', 'Enquiry follow-up updated.');
    }

    public function storeBooking(Request $request, Enquiry $enquiry): RedirectResponse
    {
        $validated = $request->validate($this->bookingRules($request));
        [$booking, $justConfirmed] = app(BookingWorkflow::class)->save($validated, enquiryId: $enquiry->id);

        return $this->bookingSaved($booking, $justConfirmed);
    }

    public function updateBooking(Request $request, Booking $booking): RedirectResponse
    {
        $validated = $request->validate($this->bookingRules($request));
        [$booking, $justConfirmed] = app(BookingWorkflow::class)->save($validated, bookingId: $booking->id);

        return $this->bookingSaved($booking, $justConfirmed);
    }

    public function storeManualBooking(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'customer_name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:160'],
            'whatsapp_consent' => ['sometimes', 'boolean'],
            ...$this->bookingRules($request),
        ]);

        if ($request->boolean('whatsapp_consent')) {
            $request->validate(['phone' => [function (string $attribute, mixed $value, \Closure $fail): void {
                if (! PhoneNumber::normalize($value)) {
                    $fail('For WhatsApp updates, enter a 10-digit Indian mobile number or an international number with + and country code.');
                }
            }]]);
        }

        [$booking, $justConfirmed] = app(BookingWorkflow::class)->save($validated, [
            'customer_name' => $validated['customer_name'],
            'whatsapp_consented_at' => $request->boolean('whatsapp_consent') ? now() : null,
            'whatsapp_consent_source' => $request->boolean('whatsapp_consent') ? 'admin_recorded_v1:user:'.$request->user()->id : null,
            'phone' => $validated['phone'],
            'email' => $validated['email'] ?? null,
        ]);

        return $this->bookingSaved($booking, $justConfirmed);
    }

    private function bookingSaved(Booking $booking, bool $justConfirmed): RedirectResponse
    {
        if ($justConfirmed) {
            app(BookingNotifications::class)->bookingConfirmed($booking);
            $this->sendBookingConfirmedMail($booking);
        }

        return redirect()->route('admin.dashboard')
            ->with('success', 'Booking saved for '.$booking->customer_name.'. Status: '.$booking->status.'.')
            ->with('open_record', $booking->enquiry_id ? 'enquiry-'.$booking->enquiry_id : 'booking-'.$booking->id);
    }

    public function storeRoomTariff(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'rule_name' => ['required', 'string', 'max:120'],
            'room_category' => ['required', 'string', Rule::in(['Cottage', 'Semi Deluxe Room', 'Twin Bed Room'])],
            'starts_on' => ['required', 'date'],
            'ends_on' => ['required', 'date', 'after_or_equal:starts_on'],
            'tariff_type' => ['required', 'string', Rule::in(['Seasonal Room Rate', 'Festive Room Rate', 'Low Season Room Rate'])],
            'price_per_night' => ['required', 'numeric', 'min:0'],
            'note' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        RoomTariff::create([
            ...$validated,
            'is_active' => $request->boolean('is_active', true),
        ]);

        return back()->with('success', 'Room tariff rule saved for '.$validated['room_category'].'.');
    }

    private function bookingRules(Request $request): array
    {
        if ($request->input('booking_action') === 'confirm') {
            $request->merge(['status' => 'Confirmed']);
        }

        $confirmed = $request->input('status') === 'Confirmed';
        $rules = [
            'services' => ['required', 'array', 'min:1'],
            'services.*' => ['string', Rule::in(['banquet', 'rooms', 'decoration', 'catering'])],
            'status' => ['required', Rule::in(['Pending Confirmation', 'Awaiting Advance', 'Advance Received', 'Confirmed', 'Cancelled'])],
            'total_amount' => ['required', 'numeric', 'min:0'],
            'advance_amount' => ['nullable', 'numeric', 'min:0', 'lte:total_amount'],
            'payment_status' => ['required', Rule::in(['Not Collected', 'Advance Requested', 'Advance Received', 'Paid', 'Refunded'])],
            'banquet_event_date' => ['nullable', 'date'],
            'banquet_event_time' => ['nullable', 'date_format:H:i'],
            'banquet_hall' => ['nullable', 'string', 'max:120'],
            'banquet_guests' => ['nullable', 'integer', 'min:1'],
            'rooms_check_in' => ['nullable', 'date'],
            'rooms_check_out' => ['nullable', 'date', 'after:rooms_check_in'],
            'room_category' => ['nullable', 'string', Rule::in(['Cottage', 'Semi Deluxe Room', 'Twin Bed Room'])],
            'rooms_needed' => ['nullable', 'integer', 'min:1'],
            'decoration_area' => ['nullable', 'string', 'max:120'],
            'decoration_theme' => ['nullable', 'string', 'max:160'],
            'decoration_guests' => ['nullable', 'integer', 'min:1'],
            'food_type' => ['nullable', 'string', 'max:120'],
            'meal_type' => ['nullable', 'string', 'max:120'],
            'menu_style' => ['nullable', 'string', 'max:160'],
            'service_level' => ['nullable', 'string', 'max:120'],
            'catering_guests' => ['nullable', 'integer', 'min:1'],
            'menu_notes' => ['nullable', 'string', 'max:300'],
            'admin_notes' => ['nullable', 'string', 'max:2000'],
        ];

        foreach ([
            'banquet' => ['banquet_event_date', 'banquet_event_time', 'banquet_hall', 'banquet_guests'],
            'rooms' => ['rooms_check_in', 'rooms_check_out', 'room_category', 'rooms_needed'],
            'decoration' => ['decoration_area', 'decoration_theme', 'decoration_guests'],
            'catering' => ['food_type', 'meal_type', 'menu_style', 'service_level', 'catering_guests', 'menu_notes'],
        ] as $service => $fields) {
            $selected = in_array($service, (array) $request->input('services', []), true);
            foreach ($fields as $field) {
                array_unshift($rules[$field], Rule::excludeIf(! $selected));
                if ($confirmed && ($service === 'rooms' || $field === 'banquet_event_date')) {
                    $rules[$field][] = Rule::requiredIf($selected);
                }
            }
        }

        return $rules;
    }

    private function bookingGuestSummary(Booking $booking): string
    {
        $details = $booking->details ?: [];

        return (string) (
            $details['banquet_guests']
            ?? $details['rooms_needed']
            ?? $details['decoration_guests']
            ?? $details['catering_guests']
            ?? 'Not shared'
        );
    }

    private function bookingDateSummary(Booking $booking): string
    {
        $details = $booking->details ?: [];

        return (string) (
            optional($booking->banquet_event_date)->format('Y-m-d')
            ?? $details['rooms_check_in']
            ?? $details['check_in']
            ?? 'Not shared'
        );
    }

    private function bookingSummary(Booking $booking): string
    {
        $details = $booking->details ?: [];
        $summary = [
            'Booking status: '.$booking->status,
            'Payment status: '.$booking->payment_status,
            'Total cost: '.($booking->total_amount !== null ? 'INR '.number_format((float) $booking->total_amount, 2) : 'Not entered'),
            'Advance amount: '.($booking->advance_amount !== null ? 'INR '.number_format((float) $booking->advance_amount, 2) : 'Not entered'),
        ];

        if (! empty($details['rooms_check_in']) || ! empty($details['rooms_check_out'])) {
            $summary[] = 'Room dates: '.($details['rooms_check_in'] ?? 'Not set').' to '.($details['rooms_check_out'] ?? 'Not set');
        }

        if (! empty($details['banquet_event_time'])) {
            $summary[] = 'Event time: '.$details['banquet_event_time'];
        }

        if (! empty($booking->admin_notes)) {
            $summary[] = 'Notes: '.$booking->admin_notes;
        }

        return implode("\n", $summary);
    }

    private function serviceSummary(array $services): string
    {
        return collect($services)
            ->map(fn ($service) => str($service)->headline()->toString())
            ->implode(', ');
    }

    private function sendBookingConfirmedMail(Booking $booking): void
    {
        if (! $booking->email) {
            return;
        }

        try {
            Mail::to($booking->email)->send(new BookingConfirmedMail($booking));
        } catch (Throwable $exception) {
            Log::warning('Unable to send booking confirmation email.', [
                'booking_id' => $booking->id,
                'email' => $booking->email,
                'error' => $exception->getMessage(),
            ]);
        }
    }
}
