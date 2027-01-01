<?php

namespace Tests\Support\Odoo;

/** What goes back over HTTP. */
final readonly class FakeOdooAnswer
{
    public function __construct(public int $status, public string $type, public string $body)
    {
    }

    public static function json(mixed $value, int $status = 200): self
    {
        return new self($status, 'application/json; charset=utf-8', json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION));
    }

    public static function xml(string $body): self
    {
        return new self(200, 'text/xml', $body);
    }

    public static function page(int $status, string $title, string $words): self
    {
        return new self($status, 'text/html; charset=utf-8', ($status === 404 ? "<!DOCTYPE html>\n" : "<!doctype html>\n<html lang=en>\n") . "<title>{$status} {$title}</title>\n<h1>{$title}</h1>\n<p>{$words}</p>\n");
    }
}
