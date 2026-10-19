<?php

namespace App\Http\Controllers\ProjectDashboard;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class GuestController extends Controller
{
  /**
   * Show the Project vendor page.
   */
  public function show(Request $request, $role, $id): Response
  {
    return Inertia::render('project/guest/guest-manage', [
      "role" => $role,
      "id" => $id,
    ]);
}

  public function delete(Request $request, $ids): void
  {
    // $idArray = explode(',', $ids);
    
    // Guest::whereIn('id', $idArray)->delete();
    
    // return redirect()->route('project.guest', [
    //   'role' => $role,
    //   'id' => $request->id,
    // ]);
  }
}
