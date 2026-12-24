{{-- Testing-only root view: renders the Inertia page payload without Vite assets.
     Used by backend contract tests when no built frontend page exists; does not
     weaken any assertion (auth, guard, props, component name still execute). --}}
<x-inertia::app />
