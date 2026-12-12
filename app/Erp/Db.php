<?php

namespace App\Erp;

use Illuminate\Support\Facades\DB as LaravelDB;
use PDO;

/**
 * Thin PDO helper used by the ERP services. Mirrors the desktop (Node) data layer:
 * rows are associative arrays and numeric columns (incl. DECIMAL) are returned as numbers.
 */
class Db
{
    private static ?PDO $pdo = null;

    public static function pdo(): PDO
    {
        if (!self::$pdo) {
            self::$pdo = LaravelDB::connection()->getPdo();
            self::$pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);
            self::$pdo->setAttribute(PDO::ATTR_STRINGIFY_FETCHES, false);
        }
        return self::$pdo;
    }

    private const NUMERIC = ['NEWDECIMAL', 'DECIMAL', 'DOUBLE', 'FLOAT', 'LONGLONG', 'LONG', 'TINY', 'SHORT', 'INT24'];

    public static function query(string $sql, array $params = []): array
    {
        $st = self::pdo()->prepare($sql);
        $st->execute(array_map([self::class, 'norm'], array_values($params)));
        if ($st->columnCount() === 0) return [];
        $casts = [];
        for ($i = 0; $i < $st->columnCount(); $i++) {
            $m = $st->getColumnMeta($i);
            $t = strtoupper($m['native_type'] ?? '');
            if (in_array($t, self::NUMERIC, true)) $casts[$m['name']] = in_array($t, ['NEWDECIMAL', 'DECIMAL', 'DOUBLE', 'FLOAT']) ? 'f' : 'i';
        }
        $rows = $st->fetchAll(PDO::FETCH_ASSOC);
        if ($casts) {
            foreach ($rows as &$r) {
                foreach ($casts as $k => $c) {
                    if (isset($r[$k]) && $r[$k] !== null && !is_int($r[$k]) && !is_float($r[$k])) $r[$k] = $c === 'f' ? (float) $r[$k] : (int) $r[$k];
                    elseif (isset($r[$k]) && $c === 'f' && is_int($r[$k])) $r[$k] = (float) $r[$k];
                }
            }
        }
        return $rows;
    }

    public static function one(string $sql, array $params = []): ?array
    {
        $r = self::query($sql, $params);
        return $r[0] ?? null;
    }

    public static function val(string $sql, array $params = [])
    {
        $r = self::one($sql, $params);
        return $r ? array_values($r)[0] : null;
    }

    public static function exec(string $sql, array $params = []): int
    {
        $st = self::pdo()->prepare($sql);
        $st->execute(array_map([self::class, 'norm'], array_values($params)));
        return $st->rowCount();
    }

    public static function insert(string $table, array $data): int
    {
        if (!$data) throw new AppError('No data for insert');
        $keys = array_keys($data);
        $sql = 'INSERT INTO `' . $table . '` (' . implode(',', array_map(fn ($k) => "`$k`", $keys)) . ') VALUES (' . implode(',', array_fill(0, count($keys), '?')) . ')';
        self::exec($sql, array_values($data));
        return (int) self::pdo()->lastInsertId();
    }

    public static function update(string $table, array $data, string $where, array $params = []): int
    {
        if (!$data) return 0;
        $sets = implode(',', array_map(fn ($k) => "`$k`=?", array_keys($data)));
        return self::exec("UPDATE `$table` SET $sets WHERE $where", array_merge(array_values($data), $params));
    }

    public static function tx(callable $fn)
    {
        return LaravelDB::transaction($fn);
    }

    /** Normalise a value for binding: arrays/objects -> JSON, booleans -> int, DateTime -> string */
    public static function norm($v)
    {
        if (is_bool($v)) return $v ? 1 : 0;
        if ($v instanceof \DateTimeInterface) return $v->format('Y-m-d H:i:s');
        if (is_array($v) || is_object($v)) return json_encode($v, JSON_UNESCAPED_UNICODE);
        return $v;
    }

    public static function in(array $vals): string
    {
        return $vals ? implode(',', array_fill(0, count($vals), '?')) : 'NULL';
    }

    public static function json($v)
    {
        if (is_array($v)) return $v;
        if ($v === null || $v === '') return null;
        $d = json_decode((string) $v, true);
        return is_array($d) ? $d : null;
    }
}
