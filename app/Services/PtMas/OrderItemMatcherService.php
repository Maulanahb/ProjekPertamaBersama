<?php

namespace App\Services\PtMas;

use App\Models\CustomerItemAlias;
use App\Models\Ingredient;
use Illuminate\Support\Collection;

class OrderItemMatcherService
{
    /**
     * Pencocokan 3 lapis (Exact Alias RS -> Exact/Normalized Master + Unit -> Top-3 Fuzzy) + deteksi selisih harga PO.
     *
     * @param  list<array{raw_name: string, quantity: float, unit: string, po_unit_price?: ?float, notes?: ?string}>  $rawItems
     * @return list<array{
     *     raw_name: string,
     *     quantity: float,
     *     unit: string,
     *     ingredient_id: ?int,
     *     matched_name: ?string,
     *     matched_unit: ?string,
     *     match_status: 'exact_alias'|'exact_master'|'fuzzy'|'unmatched',
     *     confidence: float,
     *     candidates: list<array{id: int, name: string, unit: string, contract_price: float}>,
     *     po_unit_price: ?float,
     *     contract_price: float,
     *     cost_price: float,
     *     price_discrepancy: bool,
     *     notes: ?string
     * }>
     */
    public function matchItems(int $customerId, array $rawItems, ?string $period = null, ?array $prices = null): array
    {
        $period ??= now()->format('Y-m');

        /** @var Collection<int, Ingredient> $ingredients */
        $ingredients = Ingredient::query()->where('is_active', true)->get();
        $ingredientsById = $ingredients->keyBy('id');

        $contractOverrides = $prices !== null ? null : Ingredient::activeContractPricesFor($customerId, $period)
            ->get(['ingredient_id', 'contract_price'])
            ->unique('ingredient_id')
            ->keyBy('ingredient_id');

        $resolveSellPrice = static function (Ingredient $ing) use ($contractOverrides, $prices): float {
            if ($prices !== null) {
                return (float) ($prices[$ing->id]['price'] ?? 0);
            }
            $override = $contractOverrides->get($ing->id);
            if ($override !== null) {
                return (float) $override->contract_price;
            }

            return $ing->resolveContractPriceFor(null);
        };

        $aliases = CustomerItemAlias::query()
            ->where('customer_id', $customerId)
            ->get();

        // Index master berdasarkan normalized name
        /** @var array<string, list<Ingredient>> $masterByNormName */
        $masterByNormName = [];
        foreach ($ingredients as $ing) {
            $norm = $this->normalizeForCompare($ing->name);
            $masterByNormName[$norm][] = $ing;
        }

        $results = [];
        foreach ($rawItems as $row) {
            $rawName = trim((string) ($row['raw_name'] ?? ''));
            $qty = round((float) ($row['quantity'] ?? 0), 3);
            $unit = trim((string) ($row['unit'] ?? '')) === '' ? '' : UnitNormalizer::normalize($row['unit']);
            $poPrice = isset($row['po_unit_price']) && $row['po_unit_price'] !== null ? round((float) $row['po_unit_price'], 2) : null;
            $notes = isset($row['notes']) && trim((string) $row['notes']) !== '' ? trim((string) $row['notes']) : null;

            $normAlias = CustomerItemAlias::normalize($rawName);
            $normCompare = $this->normalizeForCompare($rawName);

            $matched = null;
            $status = 'unmatched';
            $confidence = 0.0;

            // Lapis 1: Exact Alias RS — cocokkan unit_hint spesifik dulu; fallback hanya ke alias tanpa unit_hint agar multi-satuan tidak tertukar!
            $aliasMatch = $aliases->first(static fn (CustomerItemAlias $a): bool => $a->normalized_alias === $normAlias
                && trim((string) $a->unit_hint) !== ''
                && UnitNormalizer::normalize($a->unit_hint) === $unit)
                ?? $aliases->first(static fn (CustomerItemAlias $a): bool => $a->normalized_alias === $normAlias
                    && trim((string) $a->unit_hint) === '');

            if ($aliasMatch !== null && $ingredientsById->has($aliasMatch->ingredient_id)) {
                $matched = $ingredientsById->get($aliasMatch->ingredient_id);
                $status = 'exact_alias';
                $confidence = 1.0;
            }

            // Lapis 2: Exact / Normalized Master + Disambiguasi Satuan (mis. sla keriting ikat vs kg)
            if ($matched === null && isset($masterByNormName[$normCompare])) {
                $sameNameItems = $masterByNormName[$normCompare];
                $sameUnit = array_values(array_filter(
                    $sameNameItems,
                    static fn (Ingredient $i): bool => UnitNormalizer::normalize($i->unit) === $unit,
                ));

                if (count($sameUnit) === 1) {
                    $matched = $sameUnit[0];
                    $status = 'exact_master';
                    $confidence = 0.98;
                } elseif (count($sameNameItems) === 1) {
                    $matched = $sameNameItems[0];
                    $status = 'exact_master';
                    $confidence = 0.93;
                }
            }

            // Lapis 3: Fuzzy Similarity + Token Overlap + Bonus Satuan Sama
            $scored = [];
            foreach ($ingredients as $ing) {
                $ingNorm = $this->normalizeForCompare($ing->name);
                similar_text($normCompare, $ingNorm, $pct);
                $score = $pct / 100.0;

                if ($normCompare !== '' && (str_contains($ingNorm, $normCompare) || str_contains($normCompare, $ingNorm))) {
                    $score = max($score, 0.78);
                }

                // Bonus token overlap ("ayam dada" -> "ayam dada/paha")
                $rawTokens = array_filter(explode(' ', $normCompare));
                $ingTokens = array_filter(explode(' ', $ingNorm));
                $hasAllTokens = false;
                if ($rawTokens !== [] && $ingTokens !== []) {
                    $overlap = count(array_intersect($rawTokens, $ingTokens)) / max(count($rawTokens), 1);
                    $hasAllTokens = $overlap >= 1.0;
                    $score = max($score, $overlap * 0.85);
                }

                // Bonus kecocokan satuan agar sla keriting (ikat) mengalahkan sla keriting (kg)
                if (UnitNormalizer::normalize($ing->unit) === $unit) {
                    $score = min(0.99, $score + 0.08);
                }

                if ($score >= 0.45) {
                    $scored[] = ['ingredient' => $ing, 'score' => round($score, 3), 'exact_tokens' => $hasAllTokens];
                }
            }

            usort($scored, static fn (array $a, array $b): int => $b['score'] <=> $a['score']);
            // Jika ada 2+ kandidat yang memuat seluruh kata kunci (mis. sawi hijau & sawi putih), buang kandidat mirip semu seperti serai.
            $exactTokenMatches = array_values(array_filter(
                $scored,
                static fn (array $item): bool => $item['exact_tokens'],
            ));
            $topCandidates = array_slice(
                count($exactTokenMatches) >= 2 ? $exactTokenMatches : $scored,
                0,
                3,
            );

            if ($matched === null && $topCandidates !== []) {
                $best = $topCandidates[0];
                $secondScore = $topCandidates[1]['score'] ?? 0.0;

                // Jika terlalu mirip dengan 2 kandidat (misal parsley kecil vs besar), tetap 'fuzzy' biar user pilih
                if ($best['score'] >= 0.88 && ($best['score'] - $secondScore) >= 0.08) {
                    $matched = $best['ingredient'];
                    $status = 'exact_master';
                    $confidence = $best['score'];
                } elseif ($best['score'] >= 0.55) {
                    $matched = $best['ingredient'];
                    $status = 'fuzzy';
                    $confidence = $best['score'];
                }
            }

            $contractPrice = $matched instanceof Ingredient ? $resolveSellPrice($matched) : 0.0;
            $costPrice = $matched instanceof Ingredient ? (float) ($matched->standard_price ?? 0) : 0.0;
            $priceDiscrepancy = $poPrice !== null && $contractPrice > 0 && abs($poPrice - $contractPrice) > 1.0;

            $candidatesList = array_map(
                static fn (array $c): array => [
                    'id' => (int) $c['ingredient']->id,
                    'name' => $c['ingredient']->name,
                    'unit' => UnitNormalizer::normalize($c['ingredient']->unit),
                    'contract_price' => $resolveSellPrice($c['ingredient']),
                ],
                $topCandidates,
            );

            $results[] = [
                'raw_name' => $rawName,
                'quantity' => $qty,
                'unit' => $unit,
                'ingredient_id' => $matched?->id,
                'matched_name' => $matched?->name,
                'matched_unit' => $matched ? UnitNormalizer::normalize($matched->unit) : null,
                'match_status' => $status,
                'confidence' => round($confidence, 2),
                'candidates' => $candidatesList,
                'po_unit_price' => $poPrice,
                'contract_price' => $contractPrice,
                'cost_price' => $costPrice,
                'price_discrepancy' => $priceDiscrepancy,
                'notes' => $notes,
            ];
        }

        return $results;
    }

    private function normalizeForCompare(string $text): string
    {
        $clean = strtolower(str_replace(["\u{00A0}", '/', '_', '-', '(', ')'], ' ', $text));
        // Koreksi ejaan umum pasar Indonesia
        $clean = str_replace(['fillet', 'selada', 'brambang', 'telor', 'cabe', 'pitterselly'], ['filet', 'sla', 'bawang', 'telur', 'cabai', 'parsley'], $clean);

        return trim((string) preg_replace('/\s+/', ' ', $clean));
    }
}
