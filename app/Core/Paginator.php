<?php
namespace App\Core;

class Paginator
{
    public $total;
    public $page;
    public $perPage;
    public $lastPage;

    public function __construct($total, $perPage = 20, $page = 1)
    {
        $this->total = (int) $total;
        $this->perPage = max(1, (int) $perPage);
        $this->lastPage = max(1, (int) ceil($this->total / $this->perPage));
        // 总数未知（先建分页、后查总数）时不要把页码夹到第 1 页，否则翻页永远停在第一页
        $this->page = $this->total > 0
            ? min(max(1, (int) $page), $this->lastPage)
            : max(1, (int) $page);
    }

    public function offset()
    {
        return ($this->page - 1) * $this->perPage;
    }

    public function pages($window = 5)
    {
        $start = max(1, $this->page - 2);
        $end = min($this->lastPage, $start + $window - 1);
        $start = max(1, $end - $window + 1);
        return range($start, $end);
    }

    public function summary()
    {
        if ($this->total === 0) {
            return '共 0 条';
        }
        return '共 ' . $this->total . ' 条，第 ' . $this->page . ' / ' . $this->lastPage . ' 页';
    }
}
