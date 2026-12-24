<?php

namespace Tests\Support;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Routing\Route as RoutingRoute;
use ReflectionClass;
use ReflectionMethod;
use ReflectionNamedType;

/**
 * Which routes of the admin panel may WRITE a credential: a password, a key, a token or a secret, somebody's or the platform's own (G-14).
 *
 * The fourth scan beside the products', the orders' and the governance's, and the walk and its blind spots are those of StaffRouteScanner. What
 * it reads is the action, the methods the action hands its work to, and the rules of the form the action is given -- the last because a write
 * that takes its fields from `validated()` names none of them itself.
 *
 * A credential's name is looked for, not its use, so this answers with more than the writes: a screen that sends a push reads a device's token,
 * and a form that chooses how a password is recovered says the word. Its reader keeps a list of the ones a person has looked at, with the reason.
 */
final class CredentialWriteScanner extends StaffRouteScanner
{
    /** How the fields of this application spell a credential: the word on its own, or as a part of a longer name such as `map_api_key_server`. */
    private const A_CREDENTIAL = 'secrets?|password|tokens?|api_?keys?|private_?key|public_?key|access_?key|auth_?key|server_?key|secret_?key|site_?key|credentials?|passphrase';

    /** What the screens of the couriers, the channels and the accounts keep their secrets with. */
    private const A_STORE_OF_CREDENTIALS = '/\bcredentials->(?:save|rotate|put|store|forget)\(|\b\w*CredentialStore\b|\bGatewayAccountSecrets\b/';

    /** What in a method means that it stores something: asked only of a route that is opened with GET, which has no business to. */
    private const A_WRITE = '/->(?:save|update|updateOrInsert|updateWhere|updateOrCreate|insert|create|forceFill)\(|::(?:updateOrCreate|create|insert|put)\(|\bfile_put_contents\(/';

    private const IT_STORES_SOMETHING = 'a write';

    /**
     * Every route that names a credential on its way and changes something: each one that is posted to, and each one that is opened with GET and
     * stores something all the same.
     *
     * @return array<string, list<string>> the reasons, by `METHOD uri`
     */
    public function writes(): array
    {
        $found = [];
        foreach ($this->adminRoutes() as $route) {
            $reasons = $this->routeReasons(route: $route);
            $named = array_values(array_diff($reasons, [self::IT_STORES_SOMETHING]));

            if ($named !== [] && ($this->isPostedTo(route: $route) || in_array(self::IT_STORES_SOMETHING, $reasons, true))) {
                $found[$this->keyOf(route: $route)] = $named;
            }
        }
        ksort($found);

        return $found;
    }

    private function isPostedTo(RoutingRoute $route): bool
    {
        return array_diff($route->methods(), ['GET', 'HEAD']) !== [];
    }

    protected function sourceMarkers(): array
    {
        return [
            'a field that names a credential' => '/' . $this->aFieldNaming(words: self::A_CREDENTIAL) . '/i',
            'a store of credentials' => self::A_STORE_OF_CREDENTIALS,
            self::IT_STORES_SOMETHING => self::A_WRITE,
        ];
    }

    protected function markersThroughOneDelegationHop(): array
    {
        return array_keys($this->sourceMarkers());
    }

    /** @return list<string> */
    protected function nameReasons(RoutingRoute $route): array
    {
        return preg_match('/' . $this->aFieldNaming(words: self::A_CREDENTIAL) . '/i', $this->sourceOfItsForm(route: $route)) === 1
            ? ['a form that names a credential']
            : [];
    }

    /** Quoted as a key of a request or of a row, or read as a property of one. */
    private function aFieldNaming(string $words): string
    {
        return '(?:[\'"]|->)(?:[a-z0-9]+_)*(?:' . $words . ')(?:_[a-z0-9]+)*(?:[\'"]|\b(?!\())';
    }

    private function sourceOfItsForm(RoutingRoute $route): string
    {
        [$class, $method] = array_pad(explode('@', $route->getActionName(), 2), 2, '');

        if ($method === '' || !method_exists($class, $method)) {
            return '';
        }

        $source = '';
        foreach ((new ReflectionMethod($class, $method))->getParameters() as $parameter) {
            $type = $parameter->getType();
            if ($type instanceof ReflectionNamedType && !$type->isBuiltin() && is_subclass_of($type->getName(), FormRequest::class)) {
                $source .= file_get_contents((string) (new ReflectionClass($type->getName()))->getFileName());
            }
        }

        return $source;
    }
}
