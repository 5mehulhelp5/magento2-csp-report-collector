<?php
declare(strict_types=1);

namespace Mconnect\CspReportCollector\Model\ResourceModel;

use Magento\Framework\DB\Select;
use Magento\Framework\DB\Sql\Expression;
use Magento\Framework\Model\ResourceModel\Db\AbstractDb;

/**
 * All dates in mconnect_csp_report are UTC ("Y-m-d H:i:s").
 */
class Report extends AbstractDb
{
    public const TABLE = 'mconnect_csp_report';

    protected function _construct()
    {
        $this->_init(self::TABLE, 'entity_id');
    }

    /**
     * Insert a new row or raise the counter of the existing one with the same report_key.
     *
     * @param array<string, mixed> $row
     */
    public function upsert(array $row): void
    {
        $this->getConnection()->insertOnDuplicate(
            $this->getMainTable(),
            $row,
            [
                'hit_count' => new Expression('hit_count + 1'),
                'last_seen_at',
            ]
        );
    }

    /**
     * Raise the counter of an existing row only. Used when the row cap is reached.
     */
    public function touch(string $reportKey, string $nowUtc): void
    {
        $this->getConnection()->update(
            $this->getMainTable(),
            ['hit_count' => new Expression('hit_count + 1'), 'last_seen_at' => $nowUtc],
            ['report_key = ?' => $reportKey]
        );
    }

    public function countAll(): int
    {
        $connection = $this->getConnection();
        return (int)$connection->fetchOne(
            $connection->select()->from($this->getMainTable(), [new Expression('COUNT(*)')])
        );
    }

    /**
     * One line per blocked host.
     *
     * @param array<string, string> $filters keys: host, area, checkout
     * @return array<int, array<string, mixed>>
     */
    public function getHostGroups(array $filters, int $limit, int $offset): array
    {
        $connection = $this->getConnection();
        $select = $connection->select()
            ->from($this->getMainTable(), [
                'blocked_host',
                'rows_count' => new Expression('COUNT(*)'),
                'pages' => new Expression('COUNT(DISTINCT document_path)'),
                'hits' => new Expression('SUM(hit_count)'),
                'first_seen' => new Expression('MIN(first_seen_at)'),
                'last_seen' => new Expression('MAX(last_seen_at)'),
                'checkout' => new Expression('MAX(is_checkout)'),
                'directives' => new Expression("GROUP_CONCAT(DISTINCT directive ORDER BY directive SEPARATOR ', ')"),
                'areas' => new Expression("GROUP_CONCAT(DISTINCT area ORDER BY area SEPARATOR ', ')"),
            ])
            ->group('blocked_host')
            ->order('last_seen DESC')
            ->order('blocked_host ASC')
            ->limit($limit, $offset);
        $this->applyFilters($select, $filters);
        return $connection->fetchAll($select);
    }

    /**
     * @param array<string, string> $filters
     */
    public function countHostGroups(array $filters): int
    {
        $connection = $this->getConnection();
        $select = $connection->select()
            ->from($this->getMainTable(), [new Expression('COUNT(DISTINCT blocked_host)')]);
        $this->applyFilters($select, $filters);
        return (int)$connection->fetchOne($select);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getRowsForHost(string $host, int $limit = 500): array
    {
        $connection = $this->getConnection();
        return $connection->fetchAll(
            $connection->select()
                ->from($this->getMainTable())
                ->where('blocked_host = ?', $host)
                ->order('last_seen_at DESC')
                ->order('entity_id DESC')
                ->limit($limit)
        );
    }

    public function countRowsForHost(string $host): int
    {
        $connection = $this->getConnection();
        return (int)$connection->fetchOne(
            $connection->select()
                ->from($this->getMainTable(), [new Expression('COUNT(*)')])
                ->where('blocked_host = ?', $host)
        );
    }

    /**
     * @return string[]
     */
    public function getDirectivesForHost(string $host): array
    {
        $connection = $this->getConnection();
        return $connection->fetchCol(
            $connection->select()
                ->distinct(true)
                ->from($this->getMainTable(), ['directive'])
                ->where('blocked_host = ?', $host)
                ->order('directive ASC')
        );
    }

    public function deleteHost(string $host): int
    {
        return (int)$this->getConnection()->delete($this->getMainTable(), ['blocked_host = ?' => $host]);
    }

    public function deleteAll(): int
    {
        return (int)$this->getConnection()->delete($this->getMainTable());
    }

    /**
     * Delete rows not seen since the cutoff, in batches. Returns the number of deleted rows.
     */
    public function deleteOlderThan(string $beforeUtc, int $batchSize = 1000, int $maxBatches = 500): int
    {
        $connection = $this->getConnection();
        $table = $this->getMainTable();
        $deleted = 0;
        for ($i = 0; $i < $maxBatches; $i++) {
            $ids = $connection->fetchCol(
                $connection->select()
                    ->from($table, ['entity_id'])
                    ->where('last_seen_at < ?', $beforeUtc)
                    ->order('entity_id ASC')
                    ->limit($batchSize)
            );
            if (!$ids) {
                break;
            }
            $deleted += (int)$connection->delete($table, ['entity_id IN (?)' => $ids]);
            if (count($ids) < $batchSize) {
                break;
            }
        }
        return $deleted;
    }

    /**
     * Hosts with checkout rows that the alert cron has not handled yet.
     *
     * @return string[]
     */
    public function getPendingCheckoutHosts(int $limit): array
    {
        $connection = $this->getConnection();
        return $connection->fetchCol(
            $connection->select()
                ->distinct(true)
                ->from($this->getMainTable(), ['blocked_host'])
                ->where('is_checkout = ?', 1)
                ->where('alert_state = ?', 0)
                ->limit($limit)
        );
    }

    /** True when the host was already handled on a checkout page before. */
    public function isKnownCheckoutHost(string $host): bool
    {
        $connection = $this->getConnection();
        return (bool)$connection->fetchOne(
            $connection->select()
                ->from($this->getMainTable(), ['entity_id'])
                ->where('blocked_host = ?', $host)
                ->where('is_checkout = ?', 1)
                ->where('alert_state = ?', 1)
                ->limit(1)
        );
    }

    /**
     * Pending checkout rows of one host, for the alert email.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getPendingRowsForHost(string $host, int $limit = 5): array
    {
        $connection = $this->getConnection();
        return $connection->fetchAll(
            $connection->select()
                ->from($this->getMainTable(), ['directive', 'document_path', 'blocked_url', 'hit_count', 'first_seen_at'])
                ->where('blocked_host = ?', $host)
                ->where('is_checkout = ?', 1)
                ->where('alert_state = ?', 0)
                ->order('entity_id ASC')
                ->limit($limit)
        );
    }

    public function markHostHandled(string $host): void
    {
        $this->getConnection()->update(
            $this->getMainTable(),
            ['alert_state' => 1],
            ['blocked_host = ?' => $host, 'is_checkout = ?' => 1, 'alert_state = ?' => 0]
        );
    }

    public function markAllHandled(): void
    {
        $this->getConnection()->update(
            $this->getMainTable(),
            ['alert_state' => 1],
            ['is_checkout = ?' => 1, 'alert_state = ?' => 0]
        );
    }

    /**
     * @param array<string, string> $filters
     */
    private function applyFilters(Select $select, array $filters): void
    {
        $host = isset($filters['host']) ? trim((string)$filters['host']) : '';
        if ($host !== '') {
            $select->where('blocked_host LIKE ?', '%' . addcslashes($host, '\\%_') . '%');
        }
        $area = $filters['area'] ?? '';
        if ($area === 'storefront' || $area === 'admin') {
            $select->where('area = ?', $area);
        }
        if (($filters['checkout'] ?? '') === '1') {
            $select->where('is_checkout = ?', 1);
        }
    }
}
