<?php

it('enforces production configuration defaults', function () {
    expect(config('app.timezone'))->toBe('UTC')
        ->and(config('app.locale'))->toBe('en')
        ->and(config('logging.channels.daily.days'))->toBeGreaterThanOrEqual(14)
        ->and(config('logging.channels.security.days'))->toBeGreaterThanOrEqual(30)
        ->and(config('queue.failed.driver'))->toBe('database-uuids')
        ->and(config('queue.connections.database.retry_after'))->toBeGreaterThanOrEqual(90)
        ->and((float) config('shop.rate_limit_multiplier'))->toBe(1.0);
});
