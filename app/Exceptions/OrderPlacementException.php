<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Porudžbina nije prošla proveru na serveru (prazna korpa, zatvoren lokal, zona, minimum…).
 * Nosi poruke po poljima, isto kao validacija – forma ih prikazuje pored polja.
 */
class OrderPlacementException extends RuntimeException
{
    /**
     * @param  array<string, string>  $errors
     */
    public function __construct(public readonly array $errors)
    {
        parent::__construct((string) reset($errors));
    }

    /**
     * @return array<string, string>
     */
    public function errors(): array
    {
        return $this->errors;
    }
}
