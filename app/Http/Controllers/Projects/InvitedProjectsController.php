<?php

namespace App\Http\Controllers\Projects;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\ProfileDeleteRequest;
use App\Http\Requests\Settings\ProfileUpdateRequest;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class InvitedProjectsController extends Controller
{
  /**
   * Show the Wedding Project creation page.
   */
  public function create(Request $request): Response
  {
    return Inertia::render('invited_projects/create-form', [
      'mustVerifyEmail' => $request->user() instanceof MustVerifyEmail,
      'status' => $request->session()->get('status'),
    ]);
  }

  /**
   * Delete the user's profile.
   */
  public function destroy(ProfileDeleteRequest $request): RedirectResponse
  {
    // $user = $request->user();
    // Auth::logout();
    // $user->delete();
    // $request->session()->invalidate();
    // $request->session()->regenerateToken();
    // return redirect('/');
  }
}
