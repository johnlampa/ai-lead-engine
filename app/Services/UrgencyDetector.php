<?php

namespace App\Services;

class UrgencyDetector
{
    private const PATTERNS = [
        '/\b(gas (leak|smell)|smell(s|ing)?( of| like)? gas)\b/i',
        '/\b(flood(ed|ing)?|burst pipe|pipe (has )?burst|sewage)\b/i',
        '/\b(fire|smoke|sparks?|sparking|electric(al)? shock)\b(?! (alarm|detector) (battery|batteries))/i',
        '/\bno (heat|heating|power|electricity|running water)\b/i',
        '/\b(locked out|break-?in|broken into)\b/i',
        '/\bwater (is )?(pouring|gushing|coming through)\b/i',
    ];

    public function isUrgent(string $message): bool
    {
        foreach (self::PATTERNS as $pattern) {
            if (preg_match($pattern, $message)) {
                return true;
            }
        }

        return false;
    }
}
