<?php
declare(strict_types=1);
namespace Orba\Infra;

use PDO;

/**
 * Shopping list (R-23): what has to be bought in person. Two parts, both only for suppliers whose channel is "pickup" (we go and buy):
 *  - ordered: open purchase orders with what is still owed (the list taken to the shop; receipt is recorded on the receiving screen),
 *  - waiting: needs already assigned to a pickup supplier but not ordered yet (nothing to tick until procurement places the order).
 */
final class Shopping
{
    private Receiving $receiving;
    private Ordering $ordering;

    public function __construct(private PDO $pdo)
    {
        $this->receiving = new Receiving($pdo);
        $this->ordering = new Ordering($pdo);
    }

    /**
     * @param ?list<string> $locationIds null = every location
     * @return array{ordered:list<array<string,mixed>>,waiting:list<array<string,mixed>>}
     */
    public function lists(string $orgId, ?array $locationIds): array
    {
        $ordered = [];
        foreach ($this->receiving->openOrders($orgId, $locationIds) as $po) {
            if ($po['mode'] !== 'pickup') { continue; }
            $po['lines'] = array_values(array_filter($po['lines'], static fn($l) => (float)$l['remaining'] > 0.0));
            if ($po['lines'] !== []) { $ordered[] = $po; }
        }
        $waiting = [];
        foreach ($this->ordering->worklist($orgId, $locationIds)['groups'] as $g) {
            if ($g['supplier'] !== null && $g['supplier']['mode'] === 'pickup') { $waiting[] = $g; }
        }
        return ['ordered' => $ordered, 'waiting' => $waiting];
    }
}
