<?php
// src/Model/ResidentialClient.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Model;

defined('ABSPATH') || exit;

use TSSG\Works\Crm\Repository\ResidentialClientRepository;
use TSSG\Works\Utils\ValidationError;

class ResidentialClient extends AbstractClient
{
    public const TYPE = 'residential';

    // -- Field declarations

    protected function editableFields(): array
    {
        return array_merge(parent::editableFields(), [
            'first_name', 'last_name'
        ]);
    }

    protected function fieldTypes(): array
    {
        return array_merge(parent::fieldTypes(), [
            'first_name' => 'text',
            'last_name'  => 'text',
        ]);
    }

    protected function fieldConstraints(): array
    {
        return array_merge(parent::fieldConstraints(), [
            'first_name' => ['max_length' => 100],
            'last_name'  => ['max_length' => 100],
        ]);
    }

    // -- Display

    public function fullName(): string
    {
        $first = $this->first_name ?? '';
        $last  = $this->last_name  ?? '';
        $name  = trim("$first $last");

        return $name ?: 'Untitled Client';
    }

    protected function setTitle(): void
    {
        $last  = trim($this->last_name  ?? '');
        $first = trim($this->first_name ?? '');

        if ($last && $first) {
            $this->title = "$last, $first";
        } elseif ($last || $first) {
            $this->title = $last ?: $first;
        } else {
            $this->title = null;
        }
    }

    // -- Draft promotion

    /** A first or a last name, and an email or a phone number. */
    public function draftNeeds(): array
    {
        $hasName = !empty(trim($this->first_name ?? ''))
                || !empty(trim($this->last_name  ?? ''));

        $hasContact = !empty(trim($this->email ?? ''))
                   || !empty(trim($this->phone ?? ''));

        return self::needsList($hasName, $hasContact);
    }

    public function draftNeedPhrases(): array
    {
        return [
            self::NEEDS_NAME    => 'a name',
            self::NEEDS_CONTACT => 'an email or a phone number',
        ];
    }

    public function draftNameFields(): array
    {
        return ['first_name', 'last_name'];
    }

    // -- Repo

    protected static function repositoryClass(): string
    {
        return ResidentialClientRepository::class;
    }
}
