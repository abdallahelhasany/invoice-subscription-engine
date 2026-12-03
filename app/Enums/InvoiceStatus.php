<?php

namespace App\Enums;

enum InvoiceStatus: string
{
    case Open = 'open';
    case Paid = 'paid';
    case Void = 'void';
    case Uncollectible = 'uncollectible';

    public function label(): string
    {
        return ucfirst($this->value);
    }

    public function tone(): string
    {
        return match ($this) {
            self::Paid => 'ok',
            self::Open => 'warn',
            self::Void => 'muted',
            self::Uncollectible => 'danger',
        };
    }
}
