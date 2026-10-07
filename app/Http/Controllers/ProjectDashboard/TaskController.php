<?php

namespace App\Http\Controllers\ProjectDashboard;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class TaskController extends Controller
{
  /**
   * Show the Project checklist page.
   */
  public function show(Request $request, $role, $ids, $checklist_id): Response
  {
    return Inertia::render('project/checklist/task-manage', [
      "role" => $role,
      "ids" => $ids,
      "checklist_id" => $checklist_id,
    ]);
  }

  public function delete(Request $request, $role, $id, $task_id): void
  {
    // $idArray = explode(',', $ids);
    
    // Task::whereIn('id', $idArray)->delete();
    
    // return redirect()->route('project.checklist', [
    //   'role' => $role,
    //   'id' => $request->id,
    // ]);
  }
}
