<?php
namespace App\Services;

use App\Core\Db;

/**
 * 节假日日历
 * day_type: holiday = 法定节假日（休息）；workday = 调休上班日（虽然是周末但算工作日）
 */
class HolidayService
{
    private static $map = null;

    public static function clearCache()
    {
        self::$map = null;
    }

    private static function map()
    {
        if (self::$map === null) {
            self::$map = [];
            foreach (Db::all('SELECT holiday_date, day_type, name FROM holidays') as $row) {
                self::$map[$row['holiday_date']] = $row;
            }
        }
        return self::$map;
    }

    public static function all($year = null)
    {
        if ($year) {
            return Db::all('SELECT * FROM holidays WHERE year = ? ORDER BY holiday_date ASC', [(int) $year]);
        }
        return Db::all('SELECT * FROM holidays ORDER BY holiday_date ASC');
    }

    public static function years()
    {
        return Db::all('SELECT year, COUNT(*) AS cnt FROM holidays GROUP BY year ORDER BY year DESC');
    }

    public static function find($date)
    {
        $map = self::map();
        return isset($map[$date]) ? $map[$date] : null;
    }

    public static function isHoliday($date)
    {
        $row = self::find($date);
        return $row !== null && $row['day_type'] === 'holiday';
    }

    public static function isMakeupWorkday($date)
    {
        $row = self::find($date);
        return $row !== null && $row['day_type'] === 'workday';
    }

    public static function isWeekend($date)
    {
        $w = (int) date('N', strtotime($date));
        return $w >= 6;
    }

    /** 是否工作日 */
    public static function isWorkday($date)
    {
        if (self::isMakeupWorkday($date)) {
            return true;
        }
        if (self::isHoliday($date)) {
            return false;
        }
        return !self::isWeekend($date);
    }

    public static function save($date, $dayType, $name = '')
    {
        $date = trim($date);
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            return false;
        }
        $dayType = $dayType === 'workday' ? 'workday' : 'holiday';
        $year = (int) substr($date, 0, 4);
        $exists = Db::value('SELECT id FROM holidays WHERE holiday_date = ?', [$date]);
        if ($exists) {
            Db::update('holidays', ['day_type' => $dayType, 'name' => $name, 'year' => $year], 'holiday_date = ?', [$date]);
        } else {
            Db::insert('holidays', ['holiday_date' => $date, 'day_type' => $dayType, 'name' => $name, 'year' => $year]);
        }
        self::clearCache();
        return true;
    }

    /**
     * 按时间范围批量保存（例如 2026-10-01 ~ 2026-10-07 国庆节）
     * 结束日期留空 = 只保存一天
     */
    public static function saveRange($start, $end, $dayType, $name = '')
    {
        $start = trim((string) $start);
        $end = trim((string) $end);
        if ($end === '') {
            $end = $start;
        }
        if (!preg_match('/^\d{4}-\d{1,2}-\d{1,2}$/', $start) || !preg_match('/^\d{4}-\d{1,2}-\d{1,2}$/', $end)) {
            return 0;
        }
        $tsStart = strtotime($start);
        $tsEnd = strtotime($end);
        if ($tsEnd < $tsStart) {
            $tmp = $tsStart;
            $tsStart = $tsEnd;
            $tsEnd = $tmp;
        }
        $count = 0;
        for ($ts = $tsStart; $ts <= $tsEnd; $ts += 86400) {
            self::save(date('Y-m-d', $ts), $dayType, $name);
            $count++;
            if ($count > 400) {
                break;
            }
        }
        return $count;
    }

    /** 按时间范围删除 */
    public static function deleteRange($start, $end)
    {
        $start = trim((string) $start);
        $end = trim((string) $end);
        if ($end === '') {
            $end = $start;
        }
        if (!preg_match('/^\d{4}-\d{1,2}-\d{1,2}$/', $start) || !preg_match('/^\d{4}-\d{1,2}-\d{1,2}$/', $end)) {
            return 0;
        }
        if (strtotime($end) < strtotime($start)) {
            $tmp = $start;
            $start = $end;
            $end = $tmp;
        }
        $rows = Db::execute('DELETE FROM holidays WHERE holiday_date BETWEEN ? AND ?', [
            date('Y-m-d', strtotime($start)),
            date('Y-m-d', strtotime($end)),
        ]);
        self::clearCache();
        return $rows;
    }

    public static function delete($date)
    {
        Db::delete('holidays', 'holiday_date = ?', [$date]);
        self::clearCache();
    }

    /**
     * 批量导入：每行「日期 类型 名称」
     * 例：2026-10-01 假期 国庆节 / 2026-10-10 上班 调休
     */
    public static function bulkImport($text)
    {
        $ok = 0;
        $errors = [];
        foreach (preg_split('/\r\n|\r|\n/', (string) $text) as $lineNo => $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            $parts = preg_split('/[\s,，]+/u', $line);
            $date = isset($parts[0]) ? $parts[0] : '';
            $typeWord = isset($parts[1]) ? $parts[1] : '假期';
            $name = isset($parts[2]) ? implode(' ', array_slice($parts, 2)) : '';
            if (!preg_match('/^\d{4}-\d{1,2}-\d{1,2}$/', $date)) {
                $errors[] = '第 ' . ($lineNo + 1) . ' 行日期格式不对：' . $line;
                continue;
            }
            $ts = strtotime($date);
            $date = date('Y-m-d', $ts);
            $dayType = (mb_strpos($typeWord, '班') !== false) ? 'workday' : 'holiday';
            self::save($date, $dayType, $name);
            $ok++;
        }
        return ['ok' => $ok, 'errors' => $errors];
    }

    /** 统计某年工作日天数 */
    public static function workdayCount($year)
    {
        $start = $year . '-01-01';
        $end = $year . '-12-31';
        $count = 0;
        for ($ts = strtotime($start); $ts <= strtotime($end); $ts += 86400) {
            if (self::isWorkday(date('Y-m-d', $ts))) {
                $count++;
            }
        }
        return $count;
    }
}
