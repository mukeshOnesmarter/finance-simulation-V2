<p>Hello {{ $data['student']['name'] }},</p>

<p>Your FLEXEE Corporate Finance certificate is ready. The certificate PDF is attached to this email.</p>

<p>
    <strong>Course:</strong> {{ $data['course']['name'] }}<br>
    <strong>Certificate number:</strong> {{ $data['certificate']['certificate_number'] }}<br>
    <strong>Issued date:</strong> {{ $data['certificate']['issued_date_display'] ?? 'Not recorded' }}
</p>

<p>Thank you for completing the FLEXEE Corporate Finance Manufacturing simulation.</p>
