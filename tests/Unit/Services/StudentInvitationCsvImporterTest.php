<?php

use App\Services\Faculty\StudentInvitationCsvImporter;

function studentInvitationCsvImporter(): StudentInvitationCsvImporter
{
    return new StudentInvitationCsvImporter();
}

it('parses valid CSV rows', function () {
    $result = studentInvitationCsvImporter()->parse("email,name\nStudent@One.EDU,Ada\nstudent2@example.edu,Grace\n");

    expect($result['rows'])->toHaveCount(2)
        ->and($result['rows'][0]['email'])->toBe('student@one.edu')
        ->and($result['rows'][0]['name'])->toBe('Ada')
        ->and($result['rows'][1]['email'])->toBe('student2@example.edu')
        ->and($result['errors'])->toBe(0)
        ->and($result['skipped'])->toBe(0);
});

it('fails when the email header is missing', function () {
    $result = studentInvitationCsvImporter()->parse("name\nAda\n");

    expect($result['errors'])->toBe(1)
        ->and($result['rows'])->toBeEmpty()
        ->and($result['messages'][0]['message'])->toBe('CSV must include an email column.');
});

it('treats header names as case insensitive and trimmed', function () {
    $result = studentInvitationCsvImporter()->parse(" Name , EMAIL \nAda, STUDENT@EXAMPLE.EDU \n");

    expect($result['rows'])->toHaveCount(1)
        ->and($result['rows'][0]['email'])->toBe('student@example.edu')
        ->and($result['rows'][0]['name'])->toBe('Ada');
});

it('ignores blank rows', function () {
    $result = studentInvitationCsvImporter()->parse("email,name\n\nstudent@example.edu,Ada\n   \n");

    expect($result['rows'])->toHaveCount(1)
        ->and($result['rows'][0]['row_number'])->toBe(3);
});

it('reports invalid email rows', function () {
    $result = studentInvitationCsvImporter()->parse("email,name\nnot-an-email,Ada\nvalid@example.edu,Grace\n");

    expect($result['errors'])->toBe(1)
        ->and($result['rows'])->toHaveCount(1)
        ->and($result['messages'][0]['row_number'])->toBe(2)
        ->and($result['messages'][0]['message'])->toBe('Invalid email address.');
});

it('skips duplicate emails inside the same CSV with a warning', function () {
    $result = studentInvitationCsvImporter()->parse("email\nstudent@example.edu\n STUDENT@example.edu \nother@example.edu\n");

    expect($result['rows'])->toHaveCount(2)
        ->and($result['skipped'])->toBe(1)
        ->and($result['messages'][0]['type'])->toBe('warning')
        ->and($result['messages'][0]['row_number'])->toBe(3);
});

it('enforces the 500 row upload limit', function () {
    $rows = collect(range(1, 501))
        ->map(fn (int $number): string => "student{$number}@example.edu")
        ->implode("\n");

    $result = studentInvitationCsvImporter()->parse("email\n{$rows}\n");

    expect($result['errors'])->toBe(1)
        ->and($result['messages'][0]['message'])->toBe('CSV upload is limited to 500 rows.');
});

it('accepts optional names without requiring account creation data', function () {
    $result = studentInvitationCsvImporter()->parse("email,name\nstudent@example.edu,Student Name\n");

    expect($result['rows'][0])->toMatchArray([
        'email' => 'student@example.edu',
        'name' => 'Student Name',
    ]);
});
