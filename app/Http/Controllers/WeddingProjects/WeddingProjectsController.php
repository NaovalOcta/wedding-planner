<?php

namespace App\Http\Controllers\WeddingProjects;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\ProfileDeleteRequest;
use App\Http\Requests\Settings\ProfileUpdateRequest;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class WeddingProjectsController extends Controller
{
  public function isAdmin($request) {
    $isAdmin = $request->is('admin/*');
    return $isAdmin;
  }

  /**
   * Show the Wedding Project creation page.
   */
  public function create(Request $request): Response
  {
    // if ($this->isAdmin($request)) {
    //   return Inertia::render('wedding_projects/admin/create-form', [
    //     'mustVerifyEmail' => $request->user() instanceof MustVerifyEmail,
    //     'status' => $request->session()->get('status'),
    //   ]);
    // }
    return Inertia::render('invited_projects/create-form', [
      'mustVerifyEmail' => $request->user() instanceof MustVerifyEmail,
      'status' => $request->session()->get('status'),
    ]);
  }

  /**
   * Show the Wedding Project Edit Page
   */
  public function edit(Request $request): Response
  {
    return Inertia::render('wedding_projects/admin/edit-form', [
      'mustVerifyEmail' => $request->user() instanceof MustVerifyEmail,
      'status' => $request->session()->get('status'),
    ]); 
  }

  /**
   * Update the user's profile information.
   */
  public function update(ProfileUpdateRequest $request): RedirectResponse
  {
    // $request->user()->fill($request->validated());
    // if ($request->user()->isDirty('email')) {
    //     $request->user()->email_verified_at = null;
    // }
    // $request->user()->save();
    // Inertia::flash('toast', ['type' => 'success', 'message' => __('Profile updated.')]);
    // return redirect()->back();
    // return to_route('profile.edit');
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
