<?php

namespace App\Http\Controllers\ProjectDashboard;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class EventRundownController extends Controller
{
  /**
   * Show the Project Rundown page.
   */
  public function show(Request $request, $role, $id, $event_id): Response
  {
    return Inertia::render('project/event/rundown-manage', [
      "role" => $role,
      "id" => $id,
      "event_id" => $event_id 
    ]);
}

  public function delete(Request $request, $ids): void
  {
    // $idArray = explode(',', $ids);
    
    // Task::whereIn('id', $idArray)->delete();
    
    // return redirect()->route('project.checklist', [
    //   'role' => $role,
    //   'id' => $request->id,
    // ]);
  }
}
