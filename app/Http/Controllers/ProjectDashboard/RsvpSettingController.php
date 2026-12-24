<?php

namespace App\Http\Controllers\ProjectDashboard;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class RsvpSettingController extends Controller
{
  /**
   * Show the Project rsvp Setting page.
   */
  public function show(Request $request, $role, $id): Response
  {
    return Inertia::render('project/rsvp/rsvp-setting', [
      "role" => $role,
      "id" => $id,
    ]);
  }
}
