import assert from 'node:assert/strict';
import test from 'node:test';
import {
    applyRupiahInputChange,
    caretIndexForSignificantCount,
    computeEstimatedMarginPct,
    computeMovingAverage7d,
    countSignificantInputChars,
    formatRupiahInputLive,
    normalizeRupiahInputValue,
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

test('formatRupiahInputLive and normalizeRupiahInputValue handle integers, server decimals, pastes, and empty vs zero', () => {
    const cases: Array<[string, string, string]> = [
        ['90000', '90.000', '90000'],
        ['1250000', '1.250.000', '1250000'],
        ['90000.00', '90.000', '90000'],
        ['90000.5', '90.000,5', '90000.5'],
        ['90.000,5', '90.000,5', '90000.5'],
        ['90000,', '90.000,', '90000'],
        ['90000,567', '90.000,56', '90000.56'],
        ['Rp 42.500,00', '42.500', '42500'],
        ['', '', ''],
        ['0', '0', '0'],
        ['00090000', '90.000', '90000'],
        ['90.000,50', '90.000,50', '90000.5'],
        ['0,5', '0,5', '0.5'],
        [',5', '0,5', '0.5'],
    ];

    for (const [input, expectedDisplay, expectedNormalized] of cases) {
        assert.equal(
            formatRupiahInputLive(input),
            expectedDisplay,
            `formatRupiahInputLive(${JSON.stringify(input)})`,
        );
        assert.equal(
            normalizeRupiahInputValue(input),
            expectedNormalized,
            `normalizeRupiahInputValue(${JSON.stringify(input)})`,
        );
        assert.equal(
            normalizeRupiahInputValue(expectedDisplay),
            expectedNormalized,
            `normalizeRupiahInputValue(${JSON.stringify(expectedDisplay)})`,
        );
    }

    assert.equal(formatRupiahInputLive('90000,0', { preserveDecimalZeros: true }), '90.000,0');
    assert.equal(formatRupiahInputLive('90000,00', { preserveDecimalZeros: true }), '90.000,00');
    assert.equal(normalizeRupiahInputValue('90.000,00'), '90000');
});

test('countSignificantInputChars and caretIndexForSignificantCount preserve caret across thousand separators', () => {
    const endTyped = '90000';
    const endFormatted = formatRupiahInputLive(endTyped);
    assert.equal(endFormatted, '90.000');
    const endCount = countSignificantInputChars(endTyped, endTyped.length);
    assert.equal(endCount, 5);
    assert.equal(caretIndexForSignificantCount(endFormatted, endCount), endFormatted.length);

    // Insert '1' after '9' in "90.000" -> "910.000", caret stays right after '1'
    const midEdited = '910.000';
    const midFormatted = formatRupiahInputLive(midEdited);
    assert.equal(midFormatted, '910.000');
    const midCount = countSignificantInputChars(midEdited, 2);
    assert.equal(midCount, 2);
    assert.equal(caretIndexForSignificantCount(midFormatted, midCount), 2);

    // Insert '1' after '9' in "90.000" where separator moves -> "910.000" vs "9.100.000"
    const shifted = '91.00.000';
    const shiftedFormatted = formatRupiahInputLive(shifted);
    assert.equal(shiftedFormatted, '9.100.000');
    // Caret was right after '1' (index 2 in "91.00.000") -> count 2 -> index 3 in "9.100.000" (after "9.1")
    const shiftedCount = countSignificantInputChars(shifted, 2);
    assert.equal(caretIndexForSignificantCount(shiftedFormatted, shiftedCount), 3);

    assert.equal(caretIndexForSignificantCount('90.000', 0), 0);
    assert.equal(caretIndexForSignificantCount('90.000', 99), 6);
});

test('applyRupiahInputChange supports sequential dot decimals, partial pastes, full pastes, backspace, and blur normalization', () => {
    // Sequential typing: 90000 -> 90.000, 90000. -> 90.000,, 90000.5 -> 90.000,5
    let state = { display: '', normalized: '', caret: 0 };
    for (const ch of ['9', '0', '0', '0', '0']) {
        const nextRaw = state.display.slice(0, state.caret) + ch + state.display.slice(state.caret);
        state = applyRupiahInputChange(state.display, nextRaw, state.caret + 1, 'insertText', ch);
    }
    assert.deepEqual(state, { display: '90.000', normalized: '90000', caret: 6 });

    state = applyRupiahInputChange(state.display, `${state.display}.`, state.display.length + 1, 'insertText', '.');
    assert.deepEqual(state, { display: '90.000,', normalized: '90000', caret: 7 });

    state = applyRupiahInputChange(state.display, `${state.display}5`, state.display.length + 1, 'insertText', '5');
    assert.deepEqual(state, { display: '90.000,5', normalized: '90000.5', caret: 8 });

    // Partial pastes into existing formatted text must never treat generated dots as decimals
    assert.deepEqual(
        applyRupiahInputChange('90.000', '90.0005', 7, 'insertFromPaste', null),
        { display: '900.005', normalized: '900005', caret: 7 },
    );
    assert.deepEqual(
        applyRupiahInputChange('90.000', '90.0000', 7, 'insertFromPaste', null),
        { display: '900.000', normalized: '900000', caret: 7 },
    );
    assert.deepEqual(
        applyRupiahInputChange('90.000', '90.00000', 8, 'insertFromPaste', null),
        { display: '9.000.000', normalized: '9000000', caret: 9 },
    );
    assert.deepEqual(
        applyRupiahInputChange('90.000', '90.000.5', 8, 'insertFromPaste', null),
        { display: '90.000,5', normalized: '90000.5', caret: 8 },
    );

    // Full paste replacing "90.000" with English decimal capped to 2 digits
    assert.equal(formatRupiahInputLive('90000.567'), '90.000,56');
    assert.equal(normalizeRupiahInputValue('90000.567'), '90000.56');
    assert.deepEqual(
        applyRupiahInputChange('90.000', '90000.567', 9, 'insertFromPaste', null, { start: 0, end: 6 }),
        { display: '90.000,56', normalized: '90000.56', caret: 9 },
    );
    assert.deepEqual(
        applyRupiahInputChange('90.000', '90000.567', 9, 'insertFromPaste', null),
        { display: '90.000,56', normalized: '90000.56', caret: 9 },
    );

    // Full paste into empty field "90000.5" keeps caret at index 8 in "90.000,5"
    assert.deepEqual(
        applyRupiahInputChange('', '90000.5', 7, 'insertFromPaste', null),
        { display: '90.000,5', normalized: '90000.5', caret: 8 },
    );
    assert.equal(countSignificantInputChars('90000.5', 7), 7);
    assert.equal(caretIndexForSignificantCount('90.000,5', 7), 8);

    // Blur normalization drops trailing comma / zero decimals
    assert.equal(formatRupiahInputLive(normalizeRupiahInputValue('90.000,')), '90.000');
    assert.equal(formatRupiahInputLive(normalizeRupiahInputValue('90.000,00')), '90.000');
    assert.equal(formatRupiahInputLive(normalizeRupiahInputValue('90.000,50')), '90.000,5');

    // Backspace across thousand separator turns "90.000" -> "9.000"
    assert.deepEqual(
        applyRupiahInputChange('90.000', '90.00', 5, 'deleteContentBackward', null),
        { display: '9.000', normalized: '9000', caret: 5 },
    );
});
