<?php

namespace Tests\Feature;

use Tests\Support\{DisposableMysql, ReleaseJourneys, ReleaseUpgrades};
use Tests\TestCase;

/** Opt-in: configuration supplies credentials, never the database to migrate or delete. */
class ReleaseMysqlTest extends TestCase
{
    use DisposableMysql, ReleaseJourneys, ReleaseUpgrades {
        DisposableMysql::emptyReleaseDatabase insteadof ReleaseUpgrades;
    }
}
