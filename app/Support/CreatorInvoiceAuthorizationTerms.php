<?php

namespace App\Support;

final class CreatorInvoiceAuthorizationTerms
{
    public const VERSION = '2026-12-16';

    public const TEXT = 'I authorize Textile Design Hub to generate and issue creator-to-TDH tax invoices on my behalf using my verified GST details and creator-specific invoice series. I authorize Textile Design Hub to reproduce my stored handwritten signature on those invoices solely for this purpose.';

    /** @return array{version: string, text: string, sha256: string} */
    public static function snapshot(): array
    {
        return [
            'version' => self::VERSION,
            'text' => self::TEXT,
            'sha256' => hash('sha256', self::TEXT),
        ];
    }
}
