<?php

namespace App\Http\Controllers\ProjectDashboard;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class BudgetController extends Controller
{
  /**
   * Show the Project budget page.
   */
  public function show(Request $request, $role, $id): Response
  {
    return Inertia::render('project/budget/manage', [
      "role" => $role,
      "id" => $id,
    ]);
  }
}
