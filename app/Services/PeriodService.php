<?php
namespace App\Services;

use App\Core\Db;

/**
 * 周期引擎
 *
 * 截止时间默认规则：取「本周期内最后一个工作日」；若整个周期都没有工作日（如春节整周放假），
 * 顺延到假期结束后的第一个工作日。规则与单期截止时间都可以改。
 */
class PeriodService
{
    public static function types()
    {
        return Db::all('SELECT * FROM report_types ORDER BY sort_no ASC, id ASC');
    }

    public static function typeById($id)
    {
        return Db::one('SELECT * FROM report_types WHERE id = ?', [(int) $id]);
    }

    public static function typeByCode($code)
    {
        return Db::one('SELECT * FROM report_types WHERE code = ?', [$code]);
    }

    public static function saveType($id, array $data)
    {
        return Db::update('report_types', $data, 'id = ?', [(int) $id]);
    }

    // ========== 工作日计算 ==========

    public static function isWorkday($date)
    {
        return HolidayService::isWorkday($date);
    }

    /** 区间内最后一个工作日，没有则返回 null */
    public static function lastWorkdayIn($start, $end)
    {
        for ($ts = strtotime($end); $ts >= strtotime($start); $ts -= 86400) {
            $d = date('Y-m-d', $ts);
            if (self::isWorkday($d)) {
                return $d;
            }
        }
        return null;
    }

    /** 指定日期之后第一个工作日 */
    public static function firstWorkdayAfter($date)
    {
        $ts = strtotime($date) + 86400;
        for ($i = 0; $i < 400; $i++) {
            $d = date('Y-m-d', $ts);
            if (self::isWorkday($d)) {
                return $d;
            }
            $ts += 86400;
        }
        return $date;
    }

    /** 假期最后一天（从某天起连续的休息日） */
    public static function lastHolidayOfStreak($date)
    {
        $ts = strtotime($date);
        $last = $date;
        for ($i = 0; $i < 60; $i++) {
            $d = date('Y-m-d', $ts);
            if (self::isWorkday($d)) {
                break;
            }
            $last = $d;
            $ts += 86400;
        }
        return $last;
    }

    /** 周期内最后一次出现的某个星期几（1=周一 ... 7=周日） */
    public static function lastWeekdayIn($start, $end, $weekday)
    {
        for ($ts = strtotime($end); $ts >= strtotime($start); $ts -= 86400) {
            if ((int) date('N', $ts) === (int) $weekday) {
                return date('Y-m-d', $ts);
            }
        }
        return $end;
    }

    /** 计算截止时间 */
    public static function calcDeadline(array $type, $start, $end)
    {
        $policy = isset($type['holiday_policy']) ? $type['holiday_policy'] : 'last_workday';
        $weekday = isset($type['deadline_weekday']) ? (int) $type['deadline_weekday'] : 5;

        if ($policy === 'keep') {
            $day = self::lastWeekdayIn($start, $end, $weekday);
        } elseif ($policy === 'next_workday') {
            $day = self::firstWorkdayAfter($end);
        } elseif ($policy === 'post_holiday') {
            $day = self::isWorkday($end) ? $end : self::lastHolidayOfStreak($end);
        } else { // last_workday
            $day = self::lastWorkdayIn($start, $end);
            if ($day === null) {
                $day = self::firstWorkdayAfter($end);
            }
        }

        $time = isset($type['deadline_time']) && $type['deadline_time'] !== '' ? $type['deadline_time'] : '23:59';
        return $day . ' ' . $time . ':00';
    }

    // ========== 周期生成 ==========

    /** 生成某年的周期，返回 [新增数, 更新数] */
    public static function generate($typeId, $year)
    {
        $type = self::typeById($typeId);
        if (!$type) {
            return [0, 0];
        }
        $list = self::buildPeriods($type['code'], (int) $year);
        $created = 0;
        $updated = 0;
        foreach ($list as $p) {
            $deadline = self::calcDeadline($type, $p['start_date'], $p['end_date']);
            $exists = Db::one('SELECT * FROM periods WHERE type_id = ? AND year = ? AND seq_no = ?', [(int) $typeId, (int) $year, $p['seq_no']]);
            if ($exists) {
                if ((int) $exists['is_manual_deadline'] === 1) {
                    continue; // 手工改过截止时间的，不覆盖
                }
                Db::update('periods', [
                    'name'       => $p['name'],
                    'start_date' => $p['start_date'],
                    'end_date'   => $p['end_date'],
                    'deadline'   => $deadline,
                ], 'id = ?', [$exists['id']]);
                $updated++;
            } else {
                Db::insert('periods', [
                    'type_id'    => (int) $typeId,
                    'year'       => (int) $year,
                    'seq_no'     => $p['seq_no'],
                    'name'       => $p['name'],
                    'start_date' => $p['start_date'],
                    'end_date'   => $p['end_date'],
                    'deadline'   => $deadline,
                    'status'     => 0,
                ]);
                $created++;
            }
        }
        return [$created, $updated];
    }

    /** 按报表类型构造一年的周期骨架 */
    public static function buildPeriods($code, $year)
    {
        $out = [];
        if ($code === 'daily') {
            for ($ts = strtotime($year . '-01-01'); $ts <= strtotime($year . '-12-31'); $ts += 86400) {
                $d = date('Y-m-d', $ts);
                $out[] = ['seq_no' => (int) date('z', $ts) + 1, 'name' => $d . ' 日报', 'start_date' => $d, 'end_date' => $d];
            }
        } elseif ($code === 'weekly') {
            // ISO 周：周一 ~ 周日，第 1 周是包含 1 月 4 日的那一周
            $cursor = new \DateTime($year . '-01-04');
            $cursor->modify('monday this week');
            while (true) {
                $isoYear = (int) $cursor->format('o');
                if ($isoYear > $year) {
                    break;
                }
                if ($isoYear === (int) $year) {
                    $start = $cursor->format('Y-m-d');
                    $end = (clone $cursor)->modify('+6 days')->format('Y-m-d');
                    $week = (int) $cursor->format('W');
                    $out[] = ['seq_no' => $week, 'name' => $year . '年第' . $week . '周', 'start_date' => $start, 'end_date' => $end];
                }
                $cursor->modify('+7 days');
            }
        } elseif ($code === 'monthly') {
            for ($m = 1; $m <= 12; $m++) {
                $start = sprintf('%04d-%02d-01', $year, $m);
                $end = date('Y-m-t', strtotime($start));
                $out[] = ['seq_no' => $m, 'name' => $year . '年' . $m . '月', 'start_date' => $start, 'end_date' => $end];
            }
        } elseif ($code === 'quarterly') {
            for ($q = 1; $q <= 4; $q++) {
                $sm = ($q - 1) * 3 + 1;
                $em = $sm + 2;
                $start = sprintf('%04d-%02d-01', $year, $sm);
                $end = date('Y-m-t', strtotime(sprintf('%04d-%02d-01', $year, $em)));
                $out[] = ['seq_no' => $q, 'name' => $year . '年第' . $q . '季度', 'start_date' => $start, 'end_date' => $end];
            }
        } elseif ($code === 'yearly') {
            $out[] = ['seq_no' => 1, 'name' => $year . '年度', 'start_date' => $year . '-01-01', 'end_date' => $year . '-12-31'];
        }
        return $out;
    }

    // ========== 查询 ==========

    public static function listPeriods($typeId, $year)
    {
        return Db::all('SELECT * FROM periods WHERE type_id = ? AND year = ? ORDER BY seq_no ASC', [(int) $typeId, (int) $year]);
    }

    public static function periodYears()
    {
        return Db::all('SELECT DISTINCT year FROM periods ORDER BY year DESC');
    }

    /** 按日期定位周期 */
    public static function findPeriodByDate($typeId, $date)
    {
        return Db::one(
            'SELECT * FROM periods WHERE type_id = ? AND start_date <= ? AND end_date >= ? LIMIT 1',
            [(int) $typeId, $date, $date]
        );
    }

    /** 最近一个「已结束」的周期（例会/部门/公司汇总默认看上一周，方便开会） */
    public static function latestFinished($typeId, $today = null)
    {
        $today = $today ?: date('Y-m-d');
        return Db::one(
            'SELECT * FROM periods WHERE type_id = ? AND end_date < ? ORDER BY end_date DESC LIMIT 1',
            [(int) $typeId, $today]
        );
    }

    /** 当前周期（默认周报） */
    public static function currentPeriod($typeCode = 'weekly', $today = null)
    {
        $type = self::typeByCode($typeCode);
        if (!$type) {
            return null;
        }
        $today = $today ?: date('Y-m-d');
        $period = self::findPeriodByDate($type['id'], $today);
        if ($period) {
            return ['type' => $type, 'period' => $period];
        }
        // 还没生成：临时算一个（不落库）
        return null;
    }

    /** 周期的显示状态：未开始 / 进行中 / 已截止 */
    public static function displayStatus(array $period, $now = null)
    {
        $now = $now ?: date('Y-m-d H:i:s');
        if (!empty($period['deadline']) && $now > $period['deadline']) {
            return '已截止';
        }
        if ($now < $period['start_date'] . ' 00:00:00') {
            return '未开始';
        }
        return '进行中';
    }

    /** 截止规则的文字说明 */
    public static function policyLabel($policy)
    {
        $map = [
            'last_workday' => '本周期最后一个工作日（遇到节假日/休息日自动提前）',
            'keep'         => '固定星期几（不随节假日调整）',
            'next_workday' => '本周期结束后第一个工作日（顺延）',
            'post_holiday' => '假期最后一天',
        ];
        return isset($map[$policy]) ? $map[$policy] : $policy;
    }
}
