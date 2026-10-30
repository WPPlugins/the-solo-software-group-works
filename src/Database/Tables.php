<?php
// src/Database/Tables.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Database;

defined('ABSPATH') || exit;

use TSSG\Works\Apps\Apps;

/**
 * Every table class the installer creates, in creation order: the
 * platform's own (CoreTables) and then each installed app's
 * tables(), app by app in dependency order. The order is safe
 * because no platform table holds a foreign key to an app table
 * and no app table holds one to another app's. The class names
 * are full, so the autoloader finds a table wherever its root is;
 * nothing requires a file by short name any more.
 */
final class Tables
{
    /** @return list<class-string<Tables\AbstractTable>> */
    public static function all(): array
    {
        static $all = null;

        return $all ??= array_values(array_filter(
            Apps::merged('tables', CoreTables::TABLES),
            'class_exists'
        ));
    }
}
