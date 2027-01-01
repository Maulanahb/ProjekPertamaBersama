import assert from 'node:assert/strict';
import test from 'node:test';
import {
    computeEstimatedMarginPct,
    computeMovingAverage7d,
    parseIndonesianPrice,
    suggestPriceFromMargin,
    validateReferenceRange,
} from '../../../resources/js/Pages/PricePeriods/priceMath.ts';

test('computeMovingAverage7d weights by volume when total_quantity and total_value are present', () => {
    const series = computeMovingAverage7d(
        [
            {
                date: '2026-12-01',
                weighted_avg_buy_price: 30000,
                total_quantity: 100,
                total_value: 3000000,
            },
            {
                date: '2026-12-02',
                weighted_avg_buy_price: 40000,
                total_quantity: 1,
                total_value: 40000,
            },
        ],
        '2026-12-01',
    );

    assert.equal(series.byDate['2026-12-02'].value, 30099.01);
    assert.equal(series.byDate['2026-12-02'].daysInWindow, 2);
    assert.equal(series.byDate['2026-12-02'].totalQty, 101);
    assert.deepEqual(series.latest, {
        date: '2026-12-02',
        x: 1,
        value: 30099.01,
        daysInWindow: 2,
        totalQty: 101,
    });
});

test('computeMovingAverage7d enforces 7-day inclusive window and breaks line on gaps over 6 days', () => {
    const series = computeMovingAverage7d(
        [
            {
                date: '2026-12-01',
                weighted_avg_buy_price: 10000,
                total_quantity: 10,
                total_value: 100000,
            },
            {
                date: '2026-12-07',
                weighted_avg_buy_price: 20000,
                total_quantity: 10,
                total_value: 200000,
            },
            {
                date: '2026-12-08',
                weighted_avg_buy_price: 30000,
                total_quantity: 10,
                total_value: 300000,
            },
            {
                date: '2026-12-15',
                weighted_avg_buy_price: 40000,
                total_quantity: 5,
                total_value: 200000,
            },
        ],
        '2026-12-01',
    );

    assert.equal(series.byDate['2026-12-07'].daysInWindow, 2);
    assert.equal(series.byDate['2026-12-07'].value, 15000);
    assert.equal(series.byDate['2026-12-08'].daysInWindow, 2);
    assert.equal(series.byDate['2026-12-08'].value, 25000);
    assert.equal(series.byDate['2026-12-15'].daysInWindow, 1);
    assert.equal(series.byDate['2026-12-15'].value, 40000);

    const nullBreaks = series.chartPoints.filter((pt) => pt.y === null);
    assert.equal(nullBreaks.length, 1);
    assert.equal(nullBreaks[0].x, 8);
});

test('suggestPriceFromMargin and computeEstimatedMarginPct match reference examples', () => {
    const p15 = suggestPriceFromMargin(38875, 15);
    assert.equal(p15, 45736);
    assert.equal(computeEstimatedMarginPct(p15, 38875)?.toFixed(2), '15.00');

    const p20 = suggestPriceFromMargin(38875, 20);
    assert.equal(p20, 48594);
    assert.equal(computeEstimatedMarginPct(p20, 38875)?.toFixed(2), '20.00');
});

test('parseIndonesianPrice parses valid Indonesian formats and rejects ambiguous or non-positive values', () => {
    assert.deepEqual(parseIndonesianPrice('34.000'), { value: 34000, error: null });
    assert.deepEqual(parseIndonesianPrice('1.250.000'), { value: 1250000, error: null });
    assert.deepEqual(parseIndonesianPrice('34.000,50'), { value: 34000.5, error: null });
    assert.deepEqual(parseIndonesianPrice('34000.5'), { value: 34000.5, error: null });
    assert.deepEqual(parseIndonesianPrice('34.00'), { value: 34, error: null });
    assert.deepEqual(parseIndonesianPrice('Rp 29.500'), { value: 29500, error: null });

    for (const invalid of ['34,000', '34.000.50', '12.3456', '0.500', '0.001', '0', '-500']) {
        const res = parseIndonesianPrice(invalid);
        assert.equal(res.value, null, `expected null value for ${invalid}`);
        assert.ok(res.error && res.error.length > 0, `expected error message for ${invalid}`);
    }
});

test('validateReferenceRange allows 366 inclusive days and rejects 367 days', () => {
    const ok = validateReferenceRange('2026-01-01', '2027-01-01', '2027-01-01');
    assert.deepEqual(ok, { startError: null, endError: null, rangeError: null });

    const tooLong = validateReferenceRange('2025-12-30', '2026-12-31', '2026-12-31');
    assert.equal(tooLong.startError, null);
    assert.equal(tooLong.endError, null);
    assert.ok(tooLong.rangeError && tooLong.rangeError.includes('366 hari'));
});
