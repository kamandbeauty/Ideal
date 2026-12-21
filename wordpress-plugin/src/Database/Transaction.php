<?php
declare(strict_types=1);

namespace MedBooking\Database;

use RuntimeException;
use Throwable;
use wpdb;

final class Transaction
{
    public function __construct(private wpdb $db)
    {
    }

    public function run(callable $operation): mixed
    {
        if ($this->db->query('START TRANSACTION') === false) {
            throw new RuntimeException('database_error');
        }
        try {
            $result = $operation();
            if ($this->db->query('COMMIT') === false) {
                throw new RuntimeException('database_error');
            }
            return $result;
        } catch (Throwable $error) {
            $this->db->query('ROLLBACK');
            throw $error;
        }
    }

    public function read(string $query): ?array
    {
        $row = $this->db->get_row($query, ARRAY_A);
        if ($this->db->last_error !== '') {
            throw new RuntimeException('database_error');
        }
        return $row;
    }

    public function insert(string $table, array $fields): int
    {
        if ($this->db->insert($table, $fields) === false) {
            throw new RuntimeException('database_error');
        }
        return (int) $this->db->insert_id;
    }
}
