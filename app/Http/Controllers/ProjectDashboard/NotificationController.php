<?php

namespace App\Http\Controllers\ProjectDashboard;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class NotificationController extends Controller
{
  /**
   * Show the Project Notification page.
   */
  public function show(Request $request, $role, $id): Response
  {
    return Inertia::render('project/notification/notification-manage', [
      "role" => $role,
      "id" => $id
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
