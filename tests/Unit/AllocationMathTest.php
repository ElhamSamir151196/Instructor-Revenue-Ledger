<?php

// Pure unit tests — no DB, no framework booting needed for these math invariants

it('integer division truncates and never overpays due to rounding up', function () {
    // Scenario: 3 instructors, pool = 10000 cents, points = [50, 30, 20]
    $pool   = 10000;
    $points = [50, 30, 20];
    $total  = array_sum($points);

    $earnings = array_map(fn ($p) => intdiv($p * $pool, $total), $points);
    $sum      = array_sum($earnings);

    // Sum must never exceed pool (no overpay)
    expect($sum)->toBeLessThanOrEqual($pool);

    // Individual earnings are truncated (floors)
    foreach ($points as $i => $p) {
        $exact    = ($p * $pool) / $total;
        $truncated = intdiv($p * $pool, $total);
        expect($truncated)->toBeLessThanOrEqual((int) floor($exact));
        expect($truncated)->toBeGreaterThanOrEqual(0);
    }
});

it('remainder always goes to exactly one instructor — never split', function () {
    $pool   = 10000;
    $points = [50, 30, 20];
    $total  = array_sum($points);

    $earnings  = array_map(fn ($p) => intdiv($p * $pool, $total), $points);
    $remainder = $pool - array_sum($earnings);

    // Remainder is a small non-negative integer
    expect($remainder)->toBeGreaterThanOrEqual(0);
    expect($remainder)->toBeLessThan(count($points)); // at most N-1 cents

    // Add remainder to the instructor with the highest points (index 0)
    $maxIdx = array_keys($points, max($points))[0];
    $earnings[$maxIdx] += $remainder;

    expect(array_sum($earnings))->toBe($pool); // exact conservation of money
});

it('outstanding_cents never goes negative', function () {
    // Simulate the guard: outstanding = max(0, earned - paid)
    $cases = [
        [5000, 5000, 0],   // fully paid → 0
        [5000, 3000, 2000], // partially paid
        [5000, 5001, 0],   // overpaid edge (guard clamps to 0)
    ];

    foreach ($cases as [$earned, $paid, $expected]) {
        $outstanding = max(0, $earned - $paid);
        expect($outstanding)->toBe($expected);
        expect($outstanding)->toBeGreaterThanOrEqual(0);
    }
});

it('intdiv always produces integer — no float leakage', function () {
    $cases = [
        [7000, 70, 100],
        [9999, 70, 100],
        [1, 70, 100],
    ];

    foreach ($cases as [$priceCents, $sharePct, $divisor]) {
        $pool = intdiv($priceCents * $sharePct, 100);
        expect($pool)->toBeInt();

        $earned = intdiv($pool * 50, $divisor);
        expect($earned)->toBeInt();
    }
});
