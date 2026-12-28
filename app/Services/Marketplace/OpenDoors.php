<?php

namespace App\Services\Marketplace;

use App\Http\Middleware\SellerApiAuthMiddleware;
use App\Http\Middleware\SellerCenterContext;
use App\Http\Middleware\SellerStaffAccessMiddleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as Routes;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * Which doors of the shop's panel stand open to the person signed in, asked before a door is drawn.
 *
 * It decides nothing: whether an address answers is the business of the guard at the door ({@see SellerStaffAccessMiddleware}) and of the gates the route itself carries. This asks both of them the
 * same question beforehand, so that a menu does not lead to a refusal and a page does not carry a figure its reader may not see. The owner is never asked.
 */
final readonly class OpenDoors
{
    public function __construct(private SellerCenterContext $context, private SellerStaffAccessMiddleware $guard)
    {
    }

    public function isStaff(): bool
    {
        return (bool) session('seller_staff_id');
    }

    /** The person at the desk: the one who signed in, not the owner of the shop they work for. */
    public function person(): ?SellerPrincipal
    {
        $attributes = request()->attributes;
        if (!$attributes->has(self::class)) {
            $attributes->set(self::class, $attributes->get(SellerApiAuthMiddleware::PRINCIPAL) ?? $this->context->principal());
        }

        return $attributes->get(self::class);
    }

    public function may(string $permission): bool
    {
        return !$this->isStaff() || ($this->person()?->can($permission) ?? false);
    }

    /** Whether reading this address of the panel ends at the page and not at a refusal. */
    public function open(string $address): bool
    {
        if (!$this->isStaff()) {
            return true;
        }

        try {
            return $this->lets(route: Routes::getRoutes()->match(Request::create($address)), method: Request::METHOD_GET);
        } catch (HttpExceptionInterface) {
            return false;
        }
    }

    /** Whether the route of this name answers its reader, asked with the method it is called with: a form that writes needs more than a page that reads. */
    public function named(string $name): bool
    {
        if (!$this->isStaff()) {
            return true;
        }

        $route = Routes::getRoutes()->getByName($name);

        return $route !== null && $this->lets(route: $route, method: $route->methods()[0]);
    }

    /** Whether one of these addresses stands open, for a place of the menu that holds several. */
    public function anyOpen(string ...$addresses): bool
    {
        return collect($addresses)->contains($this->open(...));
    }

    private function lets(Route $route, string $method): bool
    {
        $request = Request::create(uri: '/', method: $method);
        $request->setRouteResolver(static fn (): Route => $route);

        return $this->guard->lets(staffId: session('seller_staff_id'), request: $request) && $this->passesTheGatesOf($route);
    }

    private function passesTheGatesOf(Route $route): bool
    {
        foreach (array_filter($route->gatherMiddleware(), is_string(...)) as $gate) {
            if ($gate === 'seller_owner' || (Str::startsWith($gate, 'seller_can:') && !collect(explode(',', Str::after($gate, ':')))->contains($this->may(...)))) {
                return false;
            }
        }

        return true;
    }
}
