<p>You have been invited to join the Wedding “{{ $invitation->wedding->wedding_name }}”.</p>

<p>Copy and paste this invitation token to join:</p>

<p><code>{{ $token }}</code></p>

<p>This invitation expires at {{ $invitation->expires_at->format('Y-m-d H:i') }}.</p>

<p>
    Open <a href="https://wedding-planner.example.com">Wedding Planner</a> to continue joining this Wedding.
</p>
