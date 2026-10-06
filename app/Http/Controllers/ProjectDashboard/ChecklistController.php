<?php

namespace App\Http\Controllers\ProjectDashboard;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ChecklistController extends Controller
{
  /**
   * Show the Project checklist page.
   */
  public function show(Request $request, $role, $id): Response
  {
    return Inertia::render('project/checklist/checklist-manage', [
      "role" => $role,
      "id" => $id,
    ]);
  }

  public function delete(Request $request, $role, $ids): void
  {
    // $idArray = explode(',', $ids);
    
    // Task::whereIn('id', $idArray)->delete();
    
    // return redirect()->route('project.checklist', [
    //   'role' => $role,
    //   'id' => $request->id,
    // ]);
  }
}
