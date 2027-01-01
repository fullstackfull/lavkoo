<?php

namespace Tests\Support\Odoo;

use RuntimeException;

/** Odoo said no. Each kind has the status of JSON-2 and the fault of XML-RPC that the real server was seen to answer with; see docs/odoo/lab. */
final class FakeOdooRefusal extends RuntimeException
{
    private function __construct(string $message, public readonly string $name, public readonly int $status, public readonly int $faultCode)
    {
        parent::__construct($message);
    }

    public static function key(string $message = 'Invalid apikey'): self
    {
        return new self($message, 'werkzeug.exceptions.Unauthorized', 401, 3);
    }

    public static function right(string $message): self
    {
        return new self($message, 'odoo.exceptions.AccessError', 403, 4);
    }

    public static function gone(string $model, int $id, int $userId): self
    {
        return new self("Record does not exist or has been deleted.\n(Record: {$model}({$id},), User: {$userId})", 'odoo.exceptions.MissingError', 404, 2);
    }

    public static function rule(string $message): self
    {
        return new self($message, 'odoo.exceptions.UserError', 422, 2);
    }

    public static function invalid(string $message): self
    {
        return new self($message, 'odoo.exceptions.ValidationError', 422, 2);
    }

    public static function argument(string $message): self
    {
        return new self($message, 'werkzeug.exceptions.UnprocessableEntity', 422, 1);
    }

    public static function noModel(string $model): self
    {
        return new self("the model '{$model}' does not exist", 'werkzeug.exceptions.NotFound', 404, 2);
    }

    public static function noMethod(string $model, string $method): self
    {
        return new self("The method '{$model}.{$method}' does not exist", 'werkzeug.exceptions.NotFound', 404, 1);
    }

    public static function ofPython(string $kind, string $message): self
    {
        return new self($message, "builtins.{$kind}", 500, 1);
    }

    public static function broken(string $message): self
    {
        return new self($message, 'builtins.ValueError', 500, 1);
    }
}
