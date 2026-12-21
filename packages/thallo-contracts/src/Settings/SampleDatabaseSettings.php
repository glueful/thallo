<?php

declare(strict_types=1);

namespace Thallo\Contracts\Settings;

use Glueful\Bootstrap\ApplicationContext;

/**
 * The sample database settings of the .env.example that `composer create-project` copies to .env.
 *
 * While they are in use nobody has named a database yet, so there is no stored state: what reads it
 * at boot takes the defaults, and the site can start the command that asks for the real settings.
 * Never use this for a database that was named and does not answer. That is an outage, and reading
 * "off" from it would switch workspace isolation off.
 */
final class SampleDatabaseSettings
{
    public const DATABASE = 'your_database_name';
    public const USERNAME = 'your_database_user';
    public const PASSWORD = 'your_database_password';

    /** Decided by the names alone: a sample password next to real names is a wrong password. */
    public static function inUse(ApplicationContext $context): bool
    {
        return $context->getConfig('database.engine') === 'pgsql'
            && ($context->getConfig('database.pgsql.db') === self::DATABASE
                || $context->getConfig('database.pgsql.user') === self::USERNAME);
    }
}
