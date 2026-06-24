<?php

namespace App\Http\Controllers;

use App\Enums\RoleName;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;

class DashboardRedirectController extends Controller
{
    public function __invoke(Request $request): RedirectResponse
    {
        $user = $request->user();

        return match (true) {
            $user->hasRole(RoleName::SUPER_ADMIN->value) => redirect()->route('admin.dashboard'),
            $user->hasRole(RoleName::ADMIN->value) => redirect()->route('admin.dashboard'),
            $user->hasRole(RoleName::FACULTY->value) => redirect()->route('faculty.dashboard'),
            $user->hasRole(RoleName::STUDENT->value) => redirect()->route('student.dashboard'),
            default => throw new HttpException(403, 'No dashboard is available for this account yet.'),
        };
    }
}
