<?php

namespace App\Http\Middleware;

use App\Models\DeliveryMan;
use App\Services\Identity\SignInOfAnApp;
use Closure;
use Illuminate\Http\Request;

class DeliveryManAuth
{
    public function __construct(private readonly SignInOfAnApp $signIns)
    {
    }

    /**
     * Lets in the rider whose sign-in this is, unless the shop has stopped them from working.
     *
     * @param Request $request
     * @param Closure $next
     * @return mixed
     */
    public function handle(Request $request, Closure $next): mixed
    {
        $token = explode(' ', (string) $request->header('authorization'));
        if (count($token) > 1 && strlen($token[1]) > 30) {
            $d_man = $this->signIns->holderOf(people: DeliveryMan::query(), token: $token[1]);
            if ($d_man && $d_man->is_active !== 0) {
                $this->signIns->noteTheUse();
                $request['delivery_man'] = $d_man;
                return $next($request);
            }
        }

        return response()->json([
            'auth-001' => translate('Your existing session token does not authorize you any more')
        ], 401);
    }
}
