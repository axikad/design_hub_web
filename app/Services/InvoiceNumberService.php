<?php

namespace App\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class InvoiceNumberService
{
    /** @return array{number: string, financialYear: string} */
    public function next(string $documentType, string $issuerType, ?int $issuerUserId, ?\DateTimeInterface $date = null): array
    {
        $financialYear = $this->financialYear($date);
        $issuerId = $issuerUserId ?? 0;

        DB::table('tax_document_sequences')->insertOrIgnore([
            'document_type' => $documentType,
            'financial_year' => $financialYear,
            'issuer_type' => $issuerType,
            'issuer_user_id' => $issuerId,
            'last_number' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $sequence = DB::table('tax_document_sequences')
            ->where('document_type', $documentType)
            ->where('financial_year', $financialYear)
            ->where('issuer_type', $issuerType)
            ->where('issuer_user_id', $issuerId)
            ->lockForUpdate()
            ->first();

        $next = (int) $sequence->last_number + 1;
        DB::table('tax_document_sequences')->where('id', $sequence->id)->update([
            'last_number' => $next,
            'updated_at' => now(),
        ]);

        $type = match ($documentType) {
            'bill_of_supply' => 'BOS',
            'creator_settlement_statement' => 'STMT',
            default => 'INV',
        };
        if ($issuerType === 'platform') {
            return [
                'number' => sprintf('TDH/%s/%s/%06d', $type, $financialYear, $next),
                'financialYear' => $financialYear,
            ];
        }

        $issuer = $issuerId > 0 ? $issuerId : 0;

        return [
            'number' => sprintf('TDH/%d/%s/%s/%06d', $issuer, $type, $financialYear, $next),
            'financialYear' => $financialYear,
        ];
    }

    public function financialYear(?\DateTimeInterface $date = null): string
    {
        $at = $date
            ? Carbon::instance(\DateTime::createFromInterface($date))
            : now(config('designhub.marketplace_timezone', 'Asia/Kolkata'));
        $startYear = $at->month >= 4 ? $at->year : $at->year - 1;

        return sprintf('%d-%02d', $startYear, ($startYear + 1) % 100);
    }
}
