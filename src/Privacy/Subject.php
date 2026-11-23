<?php
// src/Privacy/Subject.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Privacy;

defined('ABSPATH') || exit;

/**
 * The person a privacy request is about: the address it names and
 * what every source found under that address (PersonalData::identify()),
 * gathered by PrivacyTools::subject().
 */
final class Subject
{
    /**
     * @param list<string>                   $phones    digits only
     * @param list<array{0: string, 1: int}> $records   class and id of each record the address is
     * @param list<int>                      $clientIds the clients the address is
     */
    public function __construct(
        public readonly string $email,
        public readonly array $phones,
        public readonly array $records,
        public readonly array $clientIds
    ) {
    }
}
