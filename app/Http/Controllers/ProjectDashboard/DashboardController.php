<?php

namespace App\Http\Controllers\ProjectDashboard;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
  /**
   * Show the Project dashboard page.
   */
  public function show(Request $request, $role, $id): Response
  {
    return Inertia::render('project/dashboard/dashboard-manage', [
      "role" => $role,
      "id" => $id,
    ]);
  }
}
