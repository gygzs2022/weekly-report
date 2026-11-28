<?php
namespace App\Core;

class Db
{
    private static $pdo = null;

    public static function pdo()
    {
        if (self::$pdo === null) {
            $cfg = config('db');
            $dsn = 'mysql:host=' . $cfg['host'] . ';port=' . $cfg['port']
                 . ';dbname=' . $cfg['name'] . ';charset=' . (isset($cfg['charset']) ? $cfg['charset'] : 'utf8mb4');
            try {
                self::$pdo = new \PDO($dsn, $cfg['user'], $cfg['pass'], [
                    \PDO::ATTR_ERRMODE            => \PDO::ERRMODE_EXCEPTION,
                    \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
                    \PDO::ATTR_EMULATE_PREPARES   => false,
                ]);
            } catch (\PDOException $e) {
                throw new \RuntimeException('数据库连接失败：' . $e->getMessage());
            }
        }
        return self::$pdo;
    }

    public static function run($sql, array $params = [])
    {
        $stmt = self::pdo()->prepare($sql);
        $stmt->execute($params);
        return $stmt;
    }

    public static function all($sql, array $params = [])
    {
        return self::run($sql, $params)->fetchAll();
    }

    public static function one($sql, array $params = [])
    {
        $row = self::run($sql, $params)->fetch();
        return $row === false ? null : $row;
    }

    public static function value($sql, array $params = [])
    {
        $v = self::run($sql, $params)->fetchColumn();
        return $v === false ? null : $v;
    }

    public static function execute($sql, array $params = [])
    {
        return self::run($sql, $params)->rowCount();
    }

    /** 安全地把值转成 SQL 字面量（备份生成用） */
    public static function quote($value)
    {
        if ($value === null) {
            return 'NULL';
        }
        return self::pdo()->quote((string) $value);
    }

    /** 表名/字段名白名单断言（防御性，防止未来拼接引入注入） */
    private static function assertIdent($name)
    {
        if (!is_string($name) || !preg_match('/^[A-Za-z0-9_]+$/', $name)) {
            throw new \InvalidArgumentException('非法标识符：' . (is_string($name) ? $name : gettype($name)));
        }
    }

    public static function insert($table, array $data)
    {
        self::assertIdent($table);
        foreach (array_keys($data) as $col) { self::assertIdent($col); }
        $cols = array_keys($data);
        $sql = 'INSERT INTO ' . $table . ' (' . implode(', ', $cols) . ') VALUES ('
             . implode(', ', array_fill(0, count($cols), '?')) . ')';
        self::run($sql, array_values($data));
        return (int) self::pdo()->lastInsertId();
    }

    public static function update($table, array $data, $where, array $whereParams = [])
    {
        self::assertIdent($table);
        $sets = [];
        foreach (array_keys($data) as $col) {
            self::assertIdent($col);
            $sets[] = $col . ' = ?';
        }
        $sql = 'UPDATE ' . $table . ' SET ' . implode(', ', $sets) . ' WHERE ' . $where;
        return self::execute($sql, array_merge(array_values($data), $whereParams));
    }

    public static function delete($table, $where, array $params = [])
    {
        self::assertIdent($table);
        return self::execute('DELETE FROM ' . $table . ' WHERE ' . $where, $params);
    }

    public static function count($table, $where = '1', array $params = [])
    {
        self::assertIdent($table);
        return (int) self::value('SELECT COUNT(*) FROM ' . $table . ' WHERE ' . $where, $params);
    }

    public static function transaction(callable $fn)
    {
        $pdo = self::pdo();
        $pdo->beginTransaction();
        try {
            $result = $fn();
            $pdo->commit();
            return $result;
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }
}
