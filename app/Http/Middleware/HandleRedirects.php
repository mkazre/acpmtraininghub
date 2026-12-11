<?php

namespace App\Http\Middleware;

use App\Models\Redirect;
use Closure;
use Illuminate\Http\Request;

/** 301/302 redirect manager (old WordPress / LearnDash URLs → new paths). */
class HandleRedirects
{
    public function handle(Request $request, Closure $next)
    {
        if (! $request->isMethod('GET') || $request->is('admin*', 'livewire*', 'build/*', 'storage/*')) {
            return $next($request);
        }
        try {
            $path = '/'.trim($request->path(), '/');
            $map = Redirect::map();
            if (isset($map[$path])) {
                $r = Redirect::find($map[$path]);
                if ($r) {
                    $r->increment('hits', 1, ['last_hit_at' => now()]);
                    $to = preg_match('#^https?://#', $r->to_path) ? $r->to_path : url($r->to_path);

                    return redirect($to, $r->code);
                }
            }
        } catch (\Throwable $e) {
            // table not migrated yet
        }

        return $next($request);
    }
}
