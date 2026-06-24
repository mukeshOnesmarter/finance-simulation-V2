<x-mail::message>
# You're invited to join a FLEXEE course

Hello,

{{ $facultySender?->name ?? 'Your faculty member' }} has invited you to join **{{ $course?->name ?? 'a FLEXEE course' }}** for **{{ $institution?->name ?? 'your institution' }}**.

**Course session code:** {{ $course?->session_code }}

**Invited email:** {{ $invitation->email }}

**Invitation expires:** {{ $invitation->expires_at?->format('F j, Y') }}

Use the secure invitation link below to continue. You will set up access to the course in the next step when student registration is available.

<x-mail::button :url="$magicLinkUrl">
Open invitation
</x-mail::button>

If the button does not work, copy and paste this URL into your browser:

{{ $magicLinkUrl }}

Thanks,<br>
{{ config('app.name', 'FLEXEE') }}
</x-mail::message>

