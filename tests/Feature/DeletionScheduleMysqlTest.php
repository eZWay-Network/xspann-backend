<?php

namespace Tests\Feature;

use Tests\Support\DisposableMysql;

/** Run the same deletion transitions against an isolated MySQL database when configured. */
class DeletionScheduleMysqlTest extends DeletionScheduleTest
{
    use DisposableMysql;
}
