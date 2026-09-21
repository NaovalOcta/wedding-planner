<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AppearanceController extends Controller
{
  /**
   * Show the user's profile settings page.
   */
  public function edit(Request $request, string $page = 'manage-project'): Response
  {
    return Inertia::render('settings/appearance', [
      'mustVerifyEmail' => $request->user() instanceof MustVerifyEmail,
      'status' => $request->session()->get('status'),
    ]);
  }
}
