<?php

use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test case binding
|--------------------------------------------------------------------------
|
| Feature tests get the full Laravel application via Tests\TestCase, so they
| can use $this->getJson(), the container, and the database. Unit tests stay
| on plain PHPUnit\Framework\TestCase and must not boot the application.
|
| RefreshDatabase is opt-in per file ("uses(RefreshDatabase::class)") rather
| than bound globally: the health endpoint needs no database, and migrating
| for every feature test would slow the suite down for nothing.
|
*/

pest()->extend(TestCase::class)->in('Feature');

/*
 * The checkout suite's shared fixtures — the provinces/cities/shipping/
 * coupon world every place-order test needs. Required here rather than
 * imported per file so the helpers are in scope before the first test runs.
 */
require_once __DIR__.'/Feature/Checkout/helpers.php';
require_once __DIR__.'/Feature/Reviews/helpers.php';
require_once __DIR__.'/Feature/Admin/Foundation/helpers.php';
