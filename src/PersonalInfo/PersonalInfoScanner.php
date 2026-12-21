<?php

namespace TakahiroNago\AppFoundation\PersonalInfo;

/**
 * Finds likely personal information in a text. The rules live in llm-inspect, not in the
 * application. The package binds it to LlmInspectScanner unless the application binds another.
 */
interface PersonalInfoScanner
{
    /**
     * Each finding is the id of the rule that matched and the byte range it matched in $text.
     *
     * @return list<array{rule_id: string, start: int, end: int}>
     *
     * @throws PersonalInfoDetectionUnavailable when the text could not be checked
     */
    public function scan(#[\SensitiveParameter] string $text): array;
}
