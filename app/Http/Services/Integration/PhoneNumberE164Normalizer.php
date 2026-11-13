<?php

namespace App\Http\Services\Integration;

use libphonenumber\NumberParseException;
use libphonenumber\PhoneNumberFormat;
use libphonenumber\PhoneNumberUtil;
use RuntimeException;

/** Converts national and international phone input to a validated E.164 value. */
class PhoneNumberE164Normalizer
{
    private const PHONE_FIELD_NAMES = [
        'phone',
        'phone_number',
        'mobile',
        'mobile_number',
        'telephone',
        'celular',
        'telefono',
    ];

    public function normalize(string|int|float|null $value): string
    {
        $raw = trim((string) $value);
        if ($raw === '') {
            throw new RuntimeException('El teléfono está vacío y no se puede enviar a Markix.');
        }

        $phoneUtil = PhoneNumberUtil::getInstance();

        try {
            if (str_starts_with($raw, '+')) {
                $number = $phoneUtil->parse($raw, null);
            } elseif (preg_match('/^(?:00|011)\s*[0-9]/', $raw)) {
                $internationalDigits = preg_replace('/^\s*(?:00|011)\s*/', '', $raw) ?? '';
                $number = $phoneUtil->parse('+'.preg_replace('/\D+/', '', $internationalDigits), null);
            } else {
                $digits = preg_replace('/\D+/', '', $raw) ?? '';
                $internationalCandidate = $digits !== '' ? '+'.$digits : '';

                // Some sources include a calling code but omit the leading plus, e.g. 573001234567.
                // Accept that interpretation only when the library validates the complete number.
                if ($internationalCandidate !== '' && $this->isValidCandidate($phoneUtil, $internationalCandidate)) {
                    $number = $phoneUtil->parse($internationalCandidate, null);
                } else {
                    throw new RuntimeException('El teléfono no incluye un indicativo internacional reconocible. No es posible deducir el país solo con un número local.');
                }
            }
        } catch (NumberParseException $exception) {
            throw new RuntimeException('El teléfono no tiene un formato internacional reconocible para Markix.', previous: $exception);
        }

        if (! $phoneUtil->isValidNumber($number)) {
            throw new RuntimeException('El teléfono no es válido para el país indicado y no se envió a Markix.');
        }

        return $phoneUtil->format($number, PhoneNumberFormat::E164);
    }

    public function isPhoneField(?string $fieldName): bool
    {
        return in_array(strtolower(trim((string) $fieldName)), self::PHONE_FIELD_NAMES, true);
    }

    private function isValidCandidate(PhoneNumberUtil $phoneUtil, string $candidate): bool
    {
        try {
            $number = $phoneUtil->parse($candidate, null);

            if (! $phoneUtil->isValidNumber($number)) {
                return false;
            }

            return true;
        } catch (NumberParseException) {
            return false;
        }
    }

}
