<x-layouts.app title="WhatsApp Notifications | The Oak">
    <main class="admin-shell whatsapp-admin">
        <aside class="admin-sidebar">
            <a class="admin-brand" href="{{ route('admin.dashboard') }}">
                <img class="admin-brand-logo" src="{{ asset('images/oak/the-oak-logo.png') }}" alt="The Oak Banquet Hall">
                <span>Admin</span>
            </a>
            <div class="admin-user-card"><span>Signed in as</span><strong>{{ auth()->user()->name }}</strong></div>
            <nav class="admin-nav" aria-label="Admin navigation">
                <a href="{{ route('admin.dashboard') }}">Enquiries</a>
                <a class="active" href="{{ route('admin.whatsapp.index') }}" aria-current="page">WhatsApp Notifications</a>
                <a href="/">Customer Site</a>
            </nav>
            <form class="admin-logout-form" method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit">Logout</button>
            </form>
        </aside>
        <section class="admin-main">
            <header class="admin-header">
                <div><p class="eyebrow">Admin Workspace</p><h1>WhatsApp Notifications</h1></div>
                <span>{{ $mode }}</span>
            </header>
            @if (session('success'))
                <p class="form-success">{{ session('success') }}</p>
            @endif
            <section class="admin-panel">
                <div class="admin-panel-header"><h2>Delivery History</h2></div>
                <div class="admin-table-wrap">
                    <table class="admin-table">
                        <thead><tr><th scope="col">Notification</th><th scope="col">Recipient</th><th scope="col">Status</th><th scope="col">Created</th><th scope="col">Details</th></tr></thead>
                        <tbody>
                            @forelse ($messages as $message)
                                <tr>
                                    <td>
                                        <strong>{{ str($message->event)->headline() }}</strong>
                                        <span>{{ $message->booking_id ? 'BK-'.$message->booking_id : 'ENQ-'.$message->enquiry_id }}</span>
                                    </td>
                                    <td>+{{ $message->recipient }}<br>{{ ucfirst($message->audience) }}</td>
                                    <td><span class="whatsapp-status {{ $message->status }}">{{ ucfirst($message->status) }}</span></td>
                                    <td>{{ $message->created_at->format('d M Y, H:i') }}</td>
                                    <td class="whatsapp-error">
                                        @if ($message->last_error)<p>{{ $message->last_error }}</p>@endif
                                        <details class="whatsapp-preview">
                                            <summary>Message details</summary>
                                            <p>{{ $message->template }}</p>
                                            <ol>@foreach ($message->parameters as $parameter)<li>{{ $parameter }}</li>@endforeach</ol>
                                        </details>
                                        @if (in_array($message->status, ['failed', 'blocked'], true) && ! $message->provider_message_id)
                                            <form method="POST" action="{{ route('admin.whatsapp.retry', $message) }}">
                                                @csrf
                                                <button class="ghost-action" type="submit">Retry notification</button>
                                            </form>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="5">No WhatsApp notifications yet.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <nav class="whatsapp-pagination" aria-label="Notification pages">
                    @if ($messages->previousPageUrl())<a href="{{ $messages->previousPageUrl() }}" rel="prev">Previous</a>@else<span></span>@endif
                    @if ($messages->nextPageUrl())<a href="{{ $messages->nextPageUrl() }}" rel="next">Next</a>@endif
                </nav>
            </section>
        </section>
    </main>
</x-layouts.app>
