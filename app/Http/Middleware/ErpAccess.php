<?php

namespace App\Http\Middleware;

use App\Support\Access;
use Closure;
use Illuminate\Http\Request;

// Training ERP / CRM pages: the signed-in admin's role must allow the page or action (App\Support\Access)
class ErpAccess
{
    public function handle(Request $request, Closure $next)
    {
        $rule = Access::ruleFor($request->route());
        if($rule === null){
            return $next($request);
        }
        if($rule === 'access-page'){
            $ok = Access::can('adminUsers', 'list') || Access::can('adminRoles', 'list');
        }elseif($rule === false){
            $ok = Access::isSuper();
        }else{
            $ok = Access::can(...$rule);
        }
        if($ok){
            return $next($request);
        }
        // No dashboard for this role: open the first page it may use
        if($request->routeIs('erp.dashboard') && $request->isMethod('get')){
            return redirect(Access::home());
        }
        if($request->expectsJson()){
            return response()->json(['ok' => false, 'error' => 'Your role does not allow this action.'], 403);
        }
        abort(403, 'Your role does not allow this page or action.');
    }
}
