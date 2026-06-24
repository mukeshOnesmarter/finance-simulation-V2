<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $data['certificate']['certificate_number'] }}</title>
    <style>
        body {
            margin: 0;
            padding: 34px;
            color: #111827;
            font-family: DejaVu Sans, sans-serif;
            background: #ffffff;
        }

        .certificate {
            border: 5px solid #1f2937;
            padding: 36px 46px;
            min-height: 455px;
            text-align: center;
        }

        .eyebrow {
            color: #6b7280;
            font-size: 12px;
            font-weight: bold;
            letter-spacing: 4px;
            text-transform: uppercase;
        }

        h1 {
            margin: 12px 0 4px;
            font-size: 28px;
        }

        .subtitle {
            margin: 0;
            color: #4b5563;
            font-size: 13px;
        }

        .certifies {
            margin-top: 48px;
            color: #6b7280;
            font-size: 12px;
            letter-spacing: 3px;
            text-transform: uppercase;
        }

        .student {
            margin-top: 10px;
            font-size: 36px;
            font-weight: bold;
        }

        .completion {
            margin: 18px auto 0;
            max-width: 680px;
            color: #374151;
            font-size: 15px;
            line-height: 1.55;
        }

        .details {
            width: 100%;
            margin-top: 36px;
            border-collapse: collapse;
            text-align: left;
        }

        .details td {
            width: 50%;
            padding: 10px 14px;
            border-top: 1px solid #e5e7eb;
            vertical-align: top;
        }

        .label {
            display: block;
            color: #6b7280;
            font-size: 10px;
            font-weight: bold;
            letter-spacing: 1px;
            text-transform: uppercase;
        }

        .value {
            display: block;
            margin-top: 4px;
            font-size: 13px;
            font-weight: bold;
        }

        .footer {
            margin-top: 34px;
            text-align: left;
        }

        .signature-line {
            width: 230px;
            border-top: 1px solid #9ca3af;
            padding-top: 8px;
            font-size: 12px;
            font-weight: bold;
        }

        .revoked {
            margin-bottom: 18px;
            padding: 12px;
            border: 2px solid #991b1b;
            color: #991b1b;
            font-size: 16px;
            font-weight: bold;
            text-transform: uppercase;
        }
    </style>
</head>
<body>
    <div class="certificate">
        @if($data['certificate']['status'] === \App\Models\Certificate::STATUS_REVOKED)
            <div class="revoked">
                Certificate revoked
                @if($data['certificate']['revocation_reason'])
                    - {{ $data['certificate']['revocation_reason'] }}
                @endif
            </div>
        @endif

        <div class="eyebrow">FLEXEE</div>
        <h1>{{ $data['program']['title'] }}</h1>
        <p class="subtitle">Certificate of Completion</p>

        <div class="certifies">This certifies that</div>
        <div class="student">{{ $data['student']['name'] }}</div>
        <p class="completion">{{ $data['program']['completion_text'] }}</p>

        <table class="details">
            <tr>
                <td>
                    <span class="label">Course</span>
                    <span class="value">{{ $data['course']['name'] }}</span>
                </td>
                <td>
                    <span class="label">Institution</span>
                    <span class="value">{{ $data['institution']['name'] ?? 'Not recorded' }}</span>
                </td>
            </tr>
            <tr>
                <td>
                    <span class="label">Firm</span>
                    <span class="value">{{ $data['firm']['name'] ?? 'Not recorded' }}</span>
                </td>
                <td>
                    <span class="label">Issued date</span>
                    <span class="value">{{ $data['certificate']['issued_date_display'] ?? 'Not recorded' }}</span>
                </td>
            </tr>
            <tr>
                <td>
                    <span class="label">Certificate number</span>
                    <span class="value">{{ $data['certificate']['certificate_number'] }}</span>
                </td>
                <td>
                    <span class="label">Status</span>
                    <span class="value">{{ $data['certificate']['status'] }}</span>
                </td>
            </tr>
        </table>

        <div class="footer">
            <div class="signature-line">{{ $data['issuer']['name'] ?? 'Authorized Faculty' }}</div>
            <div class="label">Issuer</div>
        </div>
    </div>
</body>
</html>
