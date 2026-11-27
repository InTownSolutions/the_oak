<x-layouts.app title="Admin | The Oak">
    <main class="admin-shell">
        <aside class="admin-sidebar">
            <a class="admin-brand" href="/admin">
                <img class="admin-brand-logo" src="{{ asset('images/oak/the-oak-logo.png') }}" alt="The Oak Banquet Hall">
                <span>Admin</span>
            </a>
            <div class="admin-user-card">
                <span>Signed in as</span>
                <strong>{{ auth()->user()->name }}</strong>
            </div>

            <nav class="admin-nav" aria-label="Admin navigation">
                <a class="active" href="/admin" data-admin-dashboard-link>Enquiries</a>
                <a href="#manual-booking" data-manual-booking-link>Create Manual Booking</a>
                <a href="#booking-preview" data-admin-section-link>Bookings</a>
                <a href="#tariff-season" data-tariff-link>Room Tariffs</a>
                <a href="{{ route('admin.whatsapp.index') }}">WhatsApp Notifications</a>
                <a href="/">Customer Site</a>
            </nav>
            <form class="admin-logout-form" method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit">Logout</button>
            </form>
        </aside>

        <section class="admin-main">
            <header class="admin-header">
                <div>
                    <p class="eyebrow">Admin Workspace</p>
                    <h1>Enquiries & Internal Bookings</h1>
                </div>
            </header>

            @if (session('success'))
                <p class="form-success">{{ session('success') }}</p>
            @endif

            @if ($errors->any())
                <div class="form-error">
                    @foreach ($errors->all() as $error)
                        <p>{{ $error }}</p>
                    @endforeach
                </div>
            @endif

            <section class="admin-stats admin-dashboard-section" aria-label="Admin summary">
                <article>
                    <span>New</span>
                    <strong>{{ str_pad((string) $stats['new'], 2, '0', STR_PAD_LEFT) }}</strong>
                </article>
                <article>
                    <span>Contacted</span>
                    <strong>{{ str_pad((string) $stats['contacted'], 2, '0', STR_PAD_LEFT) }}</strong>
                </article>
                <article>
                    <span>In Discussion</span>
                    <strong>{{ str_pad((string) $stats['discussion'], 2, '0', STR_PAD_LEFT) }}</strong>
                </article>
                <article>
                    <span>Booked</span>
                    <strong>{{ str_pad((string) $stats['booked'], 2, '0', STR_PAD_LEFT) }}</strong>
                </article>
            </section>

            <section id="manual-booking" class="admin-panel manual-booking-panel" aria-hidden="true">
                <div class="admin-panel-header">
                    <div>
                        <h2>Create Manual Booking</h2>
                        <p>Use this when a customer calls directly or confirms outside the website enquiry flow.</p>
                    </div>
                    <div class="admin-filters">
                        <span>Direct Entry</span>
                        <span>Admin Only</span>
                    </div>
                </div>

                <form id="manualBookingForm" class="booking-builder" method="POST" action="{{ route('admin.bookings.manual-store') }}">
                    @csrf
                    <input type="hidden" name="_form_context" value="manual">
                    <div class="admin-form-grid">
                        <label>Customer Name <input name="customer_name" type="text" placeholder="Customer name" required></label>
                        <label>Phone Number <input name="phone" type="tel" placeholder="Contact number" required></label>
                        <label>Email Address <input name="email" type="email" placeholder="Email for booking confirmation"></label>
                    </div>
                    @include('partials.whatsapp-consent', ['admin' => true])

                    <div class="service-toggle-grid">
                        <label><input type="checkbox" name="services[]" value="banquet"> Banquet Hall</label>
                        <label><input type="checkbox" name="services[]" value="rooms"> Rooms</label>
                        <label><input type="checkbox" name="services[]" value="decoration"> Decoration</label>
                        <label><input type="checkbox" name="services[]" value="catering"> Catering</label>
                    </div>

                    <div class="service-form-stack">
                        <article class="service-booking-form is-visible">
                            <h4>Banquet Hall Details</h4>
                            <div class="admin-form-grid">
                                <label>Event Date <input name="banquet_event_date" type="date"></label>
                                <label>Event Time <input name="banquet_event_time" type="time"></label>
                                <label>Hall <select name="banquet_hall"><option>Main Banquet Hall</option><option>Garden Hall</option></select></label>
                                <label>Guests <input name="banquet_guests" type="number" min="1"></label>
                            </div>
                        </article>

                        <article class="service-booking-form is-visible">
                            <h4>Room Details</h4>
                            <div class="admin-form-grid">
                                <label>Check-In <input name="rooms_check_in" type="date"></label>
                                <label>Check-Out <input name="rooms_check_out" type="date"></label>
                                <label>Stay Type <select name="room_category"><option>Cottage</option><option selected>Semi Deluxe Room</option><option>Twin Bed Room</option></select></label>
                                <label>Units Needed <input name="rooms_needed" type="number" min="1"></label>
                            </div>
                        </article>

                        <article class="service-booking-form is-visible">
                            <h4>Decoration Details</h4>
                            <div class="admin-form-grid">
                                <label>Event Area <select name="decoration_area"><option>Banquet Hall</option><option>Garden Area</option><option>Entrance + Hall</option><option>Restaurant Area</option></select></label>
                                <label>Theme / Requirement <input name="decoration_theme" type="text" placeholder="Example: floral, traditional, simple stage"></label>
                                <label>Guests <input name="decoration_guests" type="number" min="1"></label>
                            </div>
                        </article>

                        <article class="service-booking-form is-visible">
                            <h4>Catering Details</h4>
                            <div class="admin-form-grid">
                                <label>Food Type <select name="food_type"><option>Vegetarian</option><option>Non-Vegetarian</option><option>Veg And Non-Veg</option><option>Need Guidance</option></select></label>
                                <label>Meal Type <select name="meal_type"><option>Lunch</option><option>Dinner</option><option>High Tea</option><option>Snacks / Quick Bites</option><option>Custom Discussion</option></select></label>
                                <label>Menu Structure <select name="menu_style"><option>Standard Lunch / Dinner Format</option><option>High Tea Format</option><option>Only Selected Items</option><option>Need Team Recommendation</option></select></label>
                                <label>Guests <input name="catering_guests" type="number" min="1"></label>
                                <label>Menu Notes <input name="menu_notes" type="text"></label>
                            </div>
                        </article>
                    </div>

                    <div class="admin-form-grid">
                        <label>Total Cost <input name="total_amount" type="number" min="0" step="0.01" placeholder="Enter final quoted amount" required></label>
                        <label>Advance Amount <input name="advance_amount" type="number" min="0" step="0.01" placeholder="Optional advance"></label>
                        <label>Booking Status
                            <select name="status">
                                <option>Pending Confirmation</option>
                                <option>Awaiting Advance</option>
                                <option>Advance Received</option>
                                <option>Confirmed</option>
                                <option>Cancelled</option>
                            </select>
                        </label>
                        <label>Payment Status
                            <select name="payment_status">
                                <option>Not Collected</option>
                                <option>Advance Requested</option>
                                <option>Advance Received</option>
                                <option>Paid</option>
                                <option>Refunded</option>
                            </select>
                        </label>
                    </div>

                    <label>
                        Booking Notes
                        <textarea name="admin_notes" rows="3" placeholder="Manual booking notes, quoted inclusions, pending confirmation"></textarea>
                    </label>

                    <div class="modal-actions">
                        <button class="ghost-action" type="submit" data-save-booking>Save Pending Booking</button>
                        <button class="primary-action" type="submit" name="booking_action" value="confirm" data-confirm-booking>Confirm Booking</button>
                    </div>
                </form>
            </section>

            <section class="admin-panel admin-dashboard-section">
                <div class="admin-panel-header">
                    <div>
                        <h2>All Customer Enquiries</h2>
                        <p>Click any row to call, update status, and create a booking for one or multiple services.</p>
                    </div>

                    <div class="admin-filters">
                        <span>{{ $adminRows->count() }} Records</span>
                        <span>Enquiries + Direct Bookings</span>
                    </div>
                </div>

                <div class="admin-table-wrap">
                    <table class="admin-table">
                        <thead>
                            <tr>
                                <th>Customer</th>
                                <th>Service</th>
                                <th>Enquiry Type</th>
                                <th>Phone</th>
                                <th>Status</th>
                                <th>Created</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($adminRows as $row)
                                @php
                                    $serviceClass = match (true) {
                                        str_contains($row['service'], 'Banquet') => 'banquet',
                                        str_contains($row['service'], 'Rooms') => 'rooms',
                                        str_contains($row['service'], 'Decoration') => 'decoration',
                                        str_contains($row['service'], 'Catering') => 'catering',
                                        default => 'banquet',
                                    };
                                    $statusClass = match ($row['status']) {
                                        'Contacted' => 'contacted',
                                        'In Discussion' => 'discussion',
                                        'Booked', 'Confirmed' => 'booked',
                                        'Pending Confirmation', 'Awaiting Advance', 'Advance Received' => 'discussion',
                                        'Cancelled', 'Closed' => 'closed',
                                        default => 'new',
                                    };
                                    $recordClass = $row['kind'] === 'booking' ? 'booking-record-row' : '';
                                @endphp
                                <tr class="enquiry-row {{ $recordClass }}" tabindex="0" data-record-id="{{ $row['record_key'] }}">
                                    <td>
                                        <strong>{{ $row['customer_name'] }}</strong>
                                        <span>{{ $row['email'] ?: 'No email shared' }}</span>
                                    </td>
                                    <td><span class="service-pill {{ $serviceClass }}">{{ $row['service'] }}</span></td>
                                    <td>{{ $row['type'] }}</td>
                                    <td>{{ $row['phone'] }}</td>
                                    <td><span class="status-pill {{ $statusClass }}">{{ $row['status'] }}</span></td>
                                    <td>{{ $row['created_at']->format('d M Y') }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="6">
                                        <strong>No enquiries or bookings yet</strong>
                                        <span>Customer submissions and internal bookings will appear here automatically.</span>
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </section>

            <section id="booking-preview" class="admin-panel booking-preview admin-dashboard-section">
                <div>
                    <h2>Recent Internal Bookings</h2>
                    <p>Created by admin after calling the customer.</p>
                </div>

                <div class="booking-card-grid">
                    @forelse ($bookings as $booking)
                        <article>
                            <span class="booking-code">BK-{{ str_pad((string) $booking->id, 4, '0', STR_PAD_LEFT) }}</span>
                            <h3>{{ $booking->customer_name }}</h3>
                            <p>{{ $booking->email ?: 'No email saved' }}</p>
                            <p>{{ collect($booking->services)->map(fn ($service) => \Illuminate\Support\Str::headline($service))->implode(', ') }}</p>
                            <p>Total: {{ $booking->total_amount !== null ? 'INR '.number_format((float) $booking->total_amount, 2) : 'Not entered' }}</p>
                            <strong>{{ $booking->status }}</strong>
                            <button class="ghost-action" type="button" data-open-record="{{ $booking->enquiry_id ? 'enquiry-'.$booking->enquiry_id : 'booking-'.$booking->id }}">View Booking</button>
                        </article>
                    @empty
                        <article>
                            <span class="booking-code">LIVE</span>
                            <h3>No bookings yet</h3>
                            <p>Confirmed bookings created from enquiries will appear here.</p>
                            <strong>Waiting</strong>
                        </article>
                    @endforelse
                </div>
            </section>

            <section id="tariff-season" class="admin-panel tariff-panel admin-switch-panel" aria-hidden="true">
                <div class="admin-panel-header">
                    <div>
                        <h2>Room Season Tariffs</h2>
                        <p>Manage room price changes during peak season, festivals, holidays, and low-demand periods.</p>
                    </div>

                    <div class="admin-filters">
                        <span>Rooms Only</span>
                        <span>Applied During Availability</span>
                    </div>
                </div>

                <div class="tariff-layout">
                    <div class="tariff-table-wrap">
                        <table class="admin-table tariff-table">
                            <thead>
                                <tr>
                                    <th>Season</th>
                                    <th>Date Range</th>
                                    <th>Category</th>
                                    <th>Nightly Price</th>
                                    <th>Adjustment</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($roomTariffs as $tariff)
                                    @php
                                        $statusText = 'Active';
                                        $statusClass = 'booked';

                                        if (! $tariff->is_active) {
                                            $statusText = 'Inactive';
                                            $statusClass = 'contacted';
                                        } elseif ($tariff->starts_on->isFuture()) {
                                            $statusText = 'Upcoming';
                                            $statusClass = 'discussion';
                                        } elseif ($tariff->ends_on->isPast()) {
                                            $statusText = 'Expired';
                                            $statusClass = 'closed';
                                        }

                                        $badgeClass = $tariff->tariff_type === 'Low Season Room Rate' ? 'discount' : 'increase';
                                    @endphp
                                    <tr>
                                        <td>
                                            <strong>{{ $tariff->rule_name }}</strong>
                                            <span>{{ $tariff->note ?: 'Applies when the stay dates overlap this tariff period.' }}</span>
                                        </td>
                                        <td>{{ $tariff->starts_on->format('d M Y') }} - {{ $tariff->ends_on->format('d M Y') }}</td>
                                        <td>{{ $tariff->room_category }}</td>
                                        <td>INR {{ number_format((float) $tariff->price_per_night) }}</td>
                                        <td><span class="tariff-badge {{ $badgeClass }}">{{ $tariff->tariff_type }}</span></td>
                                        <td><span class="status-pill {{ $statusClass }}">{{ $statusText }}</span></td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="6">
                                            <strong>No tariff rules yet</strong>
                                            <span>Add a rule to change room/cottage prices for a specific category and date range.</span>
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>

                    <form class="tariff-form" action="{{ route('admin.room-tariffs.store') }}" method="POST">
                        @csrf
                        <h3>Add Tariff Rule</h3>
                        <label>
                            Rule Name
                            <input name="rule_name" type="text" value="{{ old('rule_name', 'Festive Room Rate') }}" required>
                        </label>
                        <div class="admin-form-grid">
                            <label>Start Date <input name="starts_on" type="date" value="{{ old('starts_on') }}" required></label>
                            <label>End Date <input name="ends_on" type="date" value="{{ old('ends_on') }}" required></label>
                        </div>
                        <label>
                            Apply To Category
                            <select name="room_category" required>
                                <option value="Cottage" @selected(old('room_category') === 'Cottage')>Cottage</option>
                                <option value="Semi Deluxe Room" @selected(old('room_category', 'Semi Deluxe Room') === 'Semi Deluxe Room')>Semi Deluxe Room</option>
                                <option value="Twin Bed Room" @selected(old('room_category') === 'Twin Bed Room')>Twin Bed Room</option>
                            </select>
                        </label>
                        <div class="admin-form-grid">
                            <label>Tariff Type
                                <select name="tariff_type" required>
                                    <option value="Seasonal Room Rate" @selected(old('tariff_type') === 'Seasonal Room Rate')>Seasonal Room Rate</option>
                                    <option value="Festive Room Rate" @selected(old('tariff_type', 'Festive Room Rate') === 'Festive Room Rate')>Festive Room Rate</option>
                                    <option value="Low Season Room Rate" @selected(old('tariff_type') === 'Low Season Room Rate')>Low Season Room Rate</option>
                                </select>
                            </label>
                            <label>Nightly Price <input name="price_per_night" type="number" min="0" step="1" value="{{ old('price_per_night') }}" placeholder="Example: 4500" required></label>
                        </div>
                        <label>
                            Note For Admin
                            <textarea name="note" rows="3" placeholder="Example: Christmas and New Year pricing for this stay type">{{ old('note') }}</textarea>
                        </label>
                        <label class="inline-check">
                            <input name="is_active" type="checkbox" value="1" @checked(old('is_active', '1'))>
                            Keep this tariff active
                        </label>
                        <button class="primary-action form-action" type="submit">Save Tariff Rule</button>
                    </form>
                </div>
            </section>
        </section>
    </main>

    <div class="admin-modal" id="enquiryModal" aria-hidden="true">
        <div class="admin-modal-backdrop" data-close-modal></div>
        <section class="admin-modal-card" role="dialog" aria-modal="true" aria-labelledby="modalTitle">
            <header class="modal-header">
                <div>
                    <p class="eyebrow">Customer Details</p>
                    <h2 id="modalTitle">Customer Enquiry</h2>
                </div>
                <button class="modal-close" type="button" data-close-modal aria-label="Close modal">Close</button>
            </header>

            <div class="modal-grid">
                <aside class="modal-summary">
                    <h3 id="modalCustomer">Customer Name</h3>
                    <dl>
                        <div>
                            <dt>Phone</dt>
                            <dd id="modalPhone"></dd>
                        </div>
                        <div>
                            <dt>Email</dt>
                            <dd id="modalEmail"></dd>
                        </div>
                        <div>
                            <dt>Services</dt>
                            <dd id="modalService"></dd>
                        </div>
                        <div>
                            <dt>Enquiry Type</dt>
                            <dd id="modalType"></dd>
                        </div>
                        <div>
                            <dt>Guests</dt>
                            <dd id="modalGuests"></dd>
                        </div>
                        <div>
                            <dt>Preferred Date</dt>
                            <dd id="modalDate"></dd>
                        </div>
                        <div>
                            <dt>Created</dt>
                            <dd id="modalCreated"></dd>
                        </div>
                    </dl>
                    <p id="modalMessage"></p>
                    <details id="originalEnquiry" hidden>
                        <summary>Original Enquiry</summary>
                        <p id="originalMessage"></p>
                        <dl id="originalDetails"></dl>
                    </details>
                </aside>

                <div class="modal-workspace">
                    <div id="modalErrors" class="form-error" role="alert" hidden></div>
                    <p id="bookingStatusSummary" class="booking-status-summary" role="status" hidden></p>
                    <form id="followupForm" class="followup-box" method="POST">
                        @csrf
                        @method('PATCH')
                        <input type="hidden" name="_record_key">
                        <input type="hidden" name="_form_context" value="followup">
                        <h3>Admin Follow-Up</h3>
                        <div class="admin-form-grid">
                            <label>
                                Call Status
                                <select name="status" id="followupStatus">
                                    <option>New</option>
                                    <option>Contacted</option>
                                    <option>In Discussion</option>
                                    <option>Closed</option>
                                </select>
                            </label>
                            <label>
                                Next Follow-Up
                                <input name="next_follow_up" id="followupDate" type="date">
                            </label>
                        </div>
                        <label>
                            Admin Notes
                            <textarea name="admin_notes" id="followupNotes" rows="3" placeholder="Call notes, customer preferences, pending decisions"></textarea>
                        </label>
                        <button class="ghost-action form-action" type="submit">Save Follow-Up</button>
                    </form>

                    <form id="bookingForm" class="booking-builder" method="POST">
                        @csrf
                        <input type="hidden" name="_method" value="POST">
                        <input type="hidden" name="_record_key">
                        <input type="hidden" name="_form_context" value="booking">
                        <div class="booking-builder-header">
                            <div>
                                <h3 id="bookingFormTitle">Create Booking</h3>
                            </div>
                            <span id="selectedCount">0 selected</span>
                        </div>

                        <div class="service-toggle-grid">
                            <label><input type="checkbox" name="services[]" value="banquet" data-service-toggle> Banquet Hall</label>
                            <label><input type="checkbox" name="services[]" value="rooms" data-service-toggle> Rooms</label>
                            <label><input type="checkbox" name="services[]" value="decoration" data-service-toggle> Decoration</label>
                            <label><input type="checkbox" name="services[]" value="catering" data-service-toggle> Catering</label>
                        </div>

                        <div class="service-form-stack">
                            <article class="service-booking-form" data-service-form="banquet">
                                <h4>Banquet Hall Booking</h4>
                                <div class="admin-form-grid">
                                    <label>Event Date <input name="banquet_event_date" id="bookingBanquetDate" type="date"></label>
                                    <label>Event Time <input name="banquet_event_time" type="time"></label>
                                    <label>Hall <select name="banquet_hall"><option>Main Banquet Hall</option><option>Garden Hall</option></select></label>
                                    <label>Guests <input name="banquet_guests" id="bookingBanquetGuests" type="number" min="1"></label>
                                </div>
                                <p class="admin-availability-note">
                                    Confirmed banquet bookings block the selected date before admin can confirm.
                                </p>
                            </article>

                            <article class="service-booking-form" data-service-form="rooms">
                                <h4>Room Assignment</h4>
                                <div class="admin-form-grid">
                                    <label>Check-In <input name="rooms_check_in" id="bookingRoomCheckIn" type="date"></label>
                                    <label>Check-Out <input name="rooms_check_out" id="bookingRoomCheckOut" type="date"></label>
                                    <label>Stay Type <select name="room_category" id="bookingRoomCategory"><option>Cottage</option><option selected>Semi Deluxe Room</option><option>Twin Bed Room</option></select></label>
                                    <label>Units Needed <input name="rooms_needed" id="bookingRoomsNeeded" type="number" min="1"></label>
                                </div>
                            </article>

                            <article class="service-booking-form" data-service-form="decoration">
                                <h4>Decoration Booking</h4>
                                <div class="admin-form-grid">
                                    <label>Event Area <select name="decoration_area"><option>Banquet Hall</option><option>Garden Area</option><option>Entrance + Hall</option></select></label>
                                    <label>Theme / Requirement <input name="decoration_theme" id="bookingDecorTheme" type="text"></label>
                                    <label>Guests <input name="decoration_guests" type="number" min="1"></label>
                                </div>
                            </article>

                            <article class="service-booking-form" data-service-form="catering">
                                <h4>Catering Booking</h4>
                                <div class="admin-form-grid">
                                    <label>Food Type <select name="food_type"><option>Vegetarian</option><option>Non-Vegetarian</option><option>Veg And Non-Veg</option><option>Need Guidance</option></select></label>
                                    <label>Meal Type <select name="meal_type"><option>Lunch</option><option>Dinner</option><option>High Tea</option><option>Snacks / Quick Bites</option><option>Custom Discussion</option></select></label>
                                    <label>Menu Structure <select name="menu_style"><option>Standard Lunch / Dinner Format</option><option>High Tea Format</option><option>Only Selected Items</option><option>Need Team Recommendation</option></select></label>
                                    <label>Guests <input name="catering_guests" type="number" min="1"></label>
                                    <label>Menu Notes <input name="menu_notes" type="text"></label>
                                </div>
                            </article>
                        </div>

                        <div class="admin-form-grid">
                            <label>Total Cost <input name="total_amount" id="bookingTotalAmount" type="number" min="0" step="0.01" placeholder="Enter final quoted amount" required></label>
                            <label>Advance Amount <input name="advance_amount" id="bookingAdvanceAmount" type="number" min="0" step="0.01" placeholder="Optional advance"></label>
                            <label>Booking Status
                                <select name="status">
                                    <option>Pending Confirmation</option>
                                    <option>Awaiting Advance</option>
                                    <option>Advance Received</option>
                                    <option>Confirmed</option>
                                    <option>Cancelled</option>
                                </select>
                            </label>
                            <label>Payment Status
                                <select name="payment_status">
                                    <option>Not Collected</option>
                                    <option>Advance Requested</option>
                                    <option>Advance Received</option>
                                    <option>Paid</option>
                                    <option>Refunded</option>
                                </select>
                            </label>
                        </div>

                        <label>
                            Booking Notes
                            <textarea name="admin_notes" rows="3" placeholder="Final booking notes, quotation remarks, package confirmation"></textarea>
                        </label>

                        <div class="modal-actions">
                            <button class="ghost-action" type="button" id="resetBooking">Reset Services</button>
                            <button class="ghost-action" type="submit" data-save-booking>Save Pending Booking</button>
                            <button class="primary-action" type="submit" name="booking_action" value="confirm" data-confirm-booking>Confirm Booking</button>
                        </div>
                    </form>
                </div>
            </div>
        </section>
    </div>

    <script>
        const recordPayloads = @js($recordPayloads);
        const previousInput = @js(session()->getOldInput());
        const validationErrors = @js($errors->all());
        const savedRecord = @js(session('open_record'));
        const modal = document.getElementById('enquiryModal');
        const rows = document.querySelectorAll('.enquiry-row');
        const followupForm = document.getElementById('followupForm');
        const bookingForm = document.getElementById('bookingForm');
        const manualBookingForm = document.getElementById('manualBookingForm');
        let returnFocus = null;
        const manualBookingPanel = document.getElementById('manual-booking');
        const tariffPanel = document.getElementById('tariff-season');
        const dashboardSections = document.querySelectorAll('.admin-dashboard-section');
        const manualBookingLink = document.querySelector('[data-manual-booking-link]');
        const tariffLink = document.querySelector('[data-tariff-link]');
        const dashboardLink = document.querySelector('[data-admin-dashboard-link]');
        const adminSectionLinks = document.querySelectorAll('[data-admin-section-link]');
        const fields = {
            title: document.getElementById('modalTitle'),
            customer: document.getElementById('modalCustomer'),
            phone: document.getElementById('modalPhone'),
            email: document.getElementById('modalEmail'),
            service: document.getElementById('modalService'),
            type: document.getElementById('modalType'),
            guests: document.getElementById('modalGuests'),
            date: document.getElementById('modalDate'),
            created: document.getElementById('modalCreated'),
            message: document.getElementById('modalMessage'),
        };

        rows.forEach((row) => {
            row.addEventListener('click', () => openModal(row.dataset.recordId));
            row.addEventListener('keydown', (event) => {
                if (event.key === 'Enter') {
                    openModal(row.dataset.recordId);
                }
            });
        });

        document.querySelectorAll('[data-open-record]').forEach(button => {
            button.addEventListener('click', () => openModal(button.dataset.openRecord));
        });

        manualBookingLink.addEventListener('click', (event) => {
            event.preventDefault();
            showManualBooking();
        });

        tariffLink.addEventListener('click', (event) => {
            event.preventDefault();
            showTariffPanel();
        });

        dashboardLink.addEventListener('click', (event) => {
            event.preventDefault();
            showDashboard();
        });

        adminSectionLinks.forEach((link) => {
            link.addEventListener('click', (event) => {
                event.preventDefault();
                showDashboard(link.getAttribute('href'));
            });
        });

        document.querySelectorAll('[data-close-modal]').forEach((button) => {
            button.addEventListener('click', closeModal);
        });

        document.querySelectorAll('[data-service-toggle]').forEach((checkbox) => {
            checkbox.addEventListener('change', updateServiceForms);
        });

        document.getElementById('resetBooking').addEventListener('click', () => {
            document.querySelectorAll('[data-service-toggle]').forEach((checkbox) => {
                checkbox.checked = false;
            });
            updateServiceForms();
        });

        function openModal(recordId) {
            const record = recordPayloads[recordId];
            if (!record) return;
            const details = record.details || {};
            const isBooking = record.kind === 'booking' || record.kind === 'booked-enquiry';
            returnFocus = document.activeElement;
            bookingForm.reset();
            delete bookingForm.dataset.submitting;
            bookingForm.removeAttribute('aria-busy');
            bookingForm.dataset.persistedStatus = isBooking ? record.status : '';
            followupForm.reset();
            document.getElementById('modalErrors').hidden = true;

            fields.title.textContent = isBooking ? `Booking BK-${String(record.bookingId).padStart(4, '0')}` : 'Customer Enquiry';
            fields.customer.textContent = record.customer;
            fields.phone.textContent = record.phone;
            fields.email.textContent = record.email;
            fields.service.textContent = record.service;
            fields.type.textContent = record.type;
            fields.guests.textContent = record.guests;
            fields.date.textContent = record.preferredDate;
            fields.created.textContent = record.created;
            fields.message.textContent = record.message;
            fields.message.style.whiteSpace = 'pre-line';

            followupForm.hidden = isBooking;
            bookingForm.hidden = false;
            document.getElementById('bookingFormTitle').textContent = isBooking ? 'Booking Details' : 'Create Booking';
            const statusSummary = document.getElementById('bookingStatusSummary');
            statusSummary.hidden = !isBooking;
            statusSummary.textContent = isBooking ? `${record.status} | Payment: ${record.paymentStatus}` : '';
            const original = document.getElementById('originalEnquiry');
            original.hidden = record.kind === 'booking';
            original.open = !isBooking;
            document.getElementById('originalMessage').textContent = record.originalMessage || 'No message shared.';
            const originalDetails = document.getElementById('originalDetails');
            originalDetails.replaceChildren();
            const detailLabels = {
                event_date: 'Event date', event_type: 'Event type', check_in: 'Check-in', check_out: 'Check-out',
                room_type: 'Room category', rooms: 'Units', rooms_guests: 'Room guests', stay_purpose: 'Stay purpose',
                banquet_guests: 'Banquet guests', decor_area: 'Decoration area', theme: 'Theme', decor_guests: 'Decoration guests',
                food_type: 'Food type', meal_type: 'Meal', menu_style: 'Menu', service_level: 'Service level',
                catering_guests: 'Catering guests', selected_services: 'Requested services', upi_reference: 'UPI reference',
                estimated_total: 'Estimated total', estimated_advance: 'Estimated advance',
                banquet_event_type: 'Banquet event type', banquet_hall_preference: 'Hall preference',
                decor_areas: 'Areas to decorate', best_time_to_call: 'Best time to call',
            };
            Object.entries(record.originalDetails || {}).forEach(([key, value]) => {
                if (!detailLabels[key] || value === null || value === '' || (Array.isArray(value) && !value.length)) return;
                const group = document.createElement('div');
                const label = document.createElement('dt');
                const content = document.createElement('dd');
                label.textContent = detailLabels[key];
                content.textContent = Array.isArray(value) ? value.join(', ') : String(value);
                group.append(label, content);
                originalDetails.append(group);
            });

            followupForm.action = `/admin/enquiries/${record.id}`;
            bookingForm.action = isBooking ? `/admin/bookings/${record.bookingId}` : `/admin/enquiries/${record.id}/bookings`;
            bookingForm.elements['_method'].value = isBooking ? 'PATCH' : 'POST';
            bookingForm.elements['_record_key'].value = recordId;
            followupForm.elements['_record_key'].value = recordId;
            document.getElementById('followupStatus').value = record.status;
            document.getElementById('followupDate').value = record.nextFollowUp || '';
            document.getElementById('followupNotes').value = record.adminNotes || '';
            fillForm(bookingForm, {
                ...details,
                banquet_event_date: details.banquet_event_date ?? details.event_date ?? '',
                banquet_guests: details.banquet_guests ?? (record.guests !== 'Not shared' ? record.guests : ''),
                banquet_hall: details.banquet_hall ?? (['Main Banquet Hall', 'Garden Hall'].includes(details.banquet_hall_preference) ? details.banquet_hall_preference : 'Main Banquet Hall'),
                rooms_check_in: details.rooms_check_in ?? details.check_in ?? '',
                rooms_check_out: details.rooms_check_out ?? details.check_out ?? '',
                room_category: details.room_category ?? details.room_type ?? 'Semi Deluxe Room',
                rooms_needed: details.rooms_needed ?? details.rooms ?? '',
                total_amount: details.estimated_total ?? '',
                advance_amount: details.estimated_advance ?? '',
                decoration_theme: details.decoration_theme ?? details.theme ?? '',
                decoration_area: details.decoration_area ?? details.decor_area ?? 'Banquet Hall',
                decoration_guests: details.decoration_guests ?? details.decor_guests ?? (record.service === 'Decoration' && record.guests !== 'Not shared' ? record.guests : ''),
                catering_guests: details.catering_guests ?? (record.service === 'Catering' && record.guests !== 'Not shared' ? record.guests : ''),
                status: isBooking ? record.status : 'Pending Confirmation',
                payment_status: record.paymentStatus ?? 'Not Collected',
                admin_notes: record.adminNotes ?? '',
            });

            document.querySelectorAll('[data-service-toggle]').forEach((checkbox) => {
                checkbox.checked = serviceShouldStartChecked(checkbox.value, record, details);
            });

            updateServiceForms();
            updateBookingActions(bookingForm);
            modal.classList.add('is-open');
            modal.setAttribute('aria-hidden', 'false');
            document.body.style.overflow = 'hidden';
            modal.querySelectorAll('.modal-grid, .modal-summary, .modal-workspace').forEach(element => element.scrollTop = 0);
            modal.querySelector('.modal-close').focus();
        }

        function closeModal() {
            modal.classList.remove('is-open');
            modal.setAttribute('aria-hidden', 'true');
            document.body.style.overflow = '';
            returnFocus?.focus();
        }

        function serviceShouldStartChecked(service, enquiry, details) {
            const selected = details.selected_services || [];

            if (selected.includes(service)) {
                return true;
            }

            return {
                banquet: 'Banquet Hall',
                rooms: 'Rooms',
                decoration: 'Decoration',
                catering: 'Catering',
            }[service] === enquiry.service;
        }

        function updateServiceForms() {
            const selected = [...document.querySelectorAll('[data-service-toggle]:checked')].map((checkbox) => checkbox.value);
            document.getElementById('selectedCount').textContent = `${selected.length} selected`;
            document.querySelectorAll('[data-service-form]').forEach((form) => {
                const active = selected.includes(form.dataset.serviceForm);
                form.classList.toggle('is-visible', active);
                form.querySelectorAll('input, select, textarea').forEach(input => input.disabled = !active);
            });
        }

        function fillForm(form, values) {
            [...form.elements].forEach(input => {
                const key = input.name.replace(/\[\]$/, '');
                if (!(key in values) || key.startsWith('_') || input.type === 'submit') return;
                if (input.type === 'checkbox') {
                    input.checked = Array.isArray(values[key]) ? values[key].includes(input.value) : Boolean(Number(values[key]));
                } else {
                    const value = values[key] ?? '';
                    if (input.tagName === 'SELECT' && value && ![...input.options].some(option => option.value === String(value))) {
                        input.add(new Option(String(value), String(value)));
                    }
                    input.value = value;
                }
            });
        }

        function updateBookingActions(form) {
            const status = form.elements.status.value;
            const save = form.querySelector('[data-save-booking]');
            save.textContent = status === 'Confirmed'
                ? (form.dataset.persistedStatus === 'Confirmed' ? 'Save Changes' : 'Confirm Booking')
                : (status === 'Cancelled' ? 'Save Cancellation' : 'Save Pending Booking');
            form.querySelector('[data-confirm-booking]').hidden = status === 'Confirmed';
        }

        [bookingForm, manualBookingForm].forEach(form => {
            form.elements.status.addEventListener('change', () => updateBookingActions(form));
            form.addEventListener('submit', event => {
                if (form.dataset.submitting) {
                    event.preventDefault();
                    return;
                }
                form.dataset.submitting = 'true';
                form.setAttribute('aria-busy', 'true');
            });
            updateBookingActions(form);
        });

        function updateManualServices() {
            const selected = [...manualBookingForm.querySelectorAll('[name="services[]"]:checked')].map(input => input.value);
            manualBookingForm.querySelectorAll('.service-booking-form').forEach((section, index) => {
                const active = selected.includes(['banquet', 'rooms', 'decoration', 'catering'][index]);
                section.classList.toggle('is-visible', active);
                section.querySelectorAll('input, select, textarea').forEach(input => input.disabled = !active);
            });
        }
        manualBookingForm.querySelectorAll('[name="services[]"]').forEach(input => input.addEventListener('change', updateManualServices));
        updateManualServices();

        window.addEventListener('pageshow', () => {
            [bookingForm, manualBookingForm].forEach(form => {
                delete form.dataset.submitting;
                form.removeAttribute('aria-busy');
            });
        });

        document.addEventListener('keydown', event => {
            if (!modal.classList.contains('is-open')) return;
            if (event.key === 'Escape') closeModal();
            if (event.key === 'Tab') {
                const focusable = [...modal.querySelectorAll('button, input, select, textarea, summary, [tabindex]')]
                    .filter(element => !element.disabled && element.getClientRects().length);
                const first = focusable[0], last = focusable[focusable.length - 1];
                if (event.shiftKey && document.activeElement === first) { event.preventDefault(); last.focus(); }
                else if (!event.shiftKey && document.activeElement === last) { event.preventDefault(); first.focus(); }
            }
        });

        function showManualBooking() {
            hideDashboardSections();
            hideTariffPanel();

            manualBookingPanel.classList.add('is-visible');
            manualBookingPanel.setAttribute('aria-hidden', 'false');
            setActiveAdminLink(manualBookingLink);
            manualBookingPanel.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }

        function showTariffPanel() {
            hideDashboardSections();
            hideManualBooking();

            tariffPanel.classList.add('is-visible');
            tariffPanel.setAttribute('aria-hidden', 'false');
            setActiveAdminLink(tariffLink);
            tariffPanel.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }

        function showDashboard(targetSelector = null) {
            dashboardSections.forEach((section) => {
                section.classList.remove('is-hidden');
            });

            hideManualBooking();
            hideTariffPanel();
            setActiveAdminLink(dashboardLink);

            if (targetSelector) {
                document.querySelector(targetSelector)?.scrollIntoView({ behavior: 'smooth', block: 'start' });
                return;
            }

            window.scrollTo({ top: 0, behavior: 'smooth' });
        }

        function hideDashboardSections() {
            dashboardSections.forEach((section) => {
                section.classList.add('is-hidden');
            });
        }

        function hideManualBooking() {
            manualBookingPanel.classList.remove('is-visible');
            manualBookingPanel.setAttribute('aria-hidden', 'true');
        }

        function hideTariffPanel() {
            tariffPanel.classList.remove('is-visible');
            tariffPanel.setAttribute('aria-hidden', 'true');
        }

        function setActiveAdminLink(activeLink) {
            [dashboardLink, manualBookingLink, tariffLink, ...adminSectionLinks].forEach((link) => {
                link.classList.toggle('active', link === activeLink);
            });
        }

        if (validationErrors.length && previousInput._record_key) {
            openModal(previousInput._record_key);
            const form = previousInput._form_context === 'followup' ? followupForm : bookingForm;
            fillForm(form, { services: [], ...previousInput });
            updateServiceForms();
            updateBookingActions(bookingForm);
            const errorBox = document.getElementById('modalErrors');
            errorBox.textContent = validationErrors.join(' ');
            errorBox.hidden = false;
        } else if (validationErrors.length && previousInput._form_context === 'manual') {
            showManualBooking();
            fillForm(manualBookingForm, { services: [], ...previousInput });
            updateBookingActions(manualBookingForm);
            updateManualServices();
        } else if (savedRecord) {
            openModal(savedRecord);
        }
    </script>
</x-layouts.app>
