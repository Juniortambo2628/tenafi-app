<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Problem;
use App\Services\SystemHealth;
use App\Support\LocalTime;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class SystemController extends Controller
{
    private const DAYS = 7;

    public function index(SystemHealth $health)
    {
        return Inertia::render('Admin/System/Index', [
            'checks' => $health->checks(),
            'problems' => Problem::where('day', '>', LocalTime::now()->subDays(self::DAYS)->toDateString())
                ->orderByDesc('last_at')->limit(100)->get()
                ->map(fn (Problem $p) => ['id' => $p->id, 'kind' => $p->kind, 'name' => $p->name, 'times' => $p->times, 'last' => LocalTime::of($p->last_at)->format('j M, H:i')]),
            'phpVersion' => PHP_VERSION,
            'laravelVersion' => Application::VERSION,
            'dbSize' => $this->databaseSize(),
            'serverTime' => now()->toDateTimeString(),
        ]);
    }

    /** MySQL keeps its tables' sizes; the SQLite used for development doesn't. */
    private function databaseSize(): ?string
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            return null;
        }
        $size = DB::select('SELECT ROUND(SUM(data_length + index_length) / 1024 / 1024, 2) AS size_mb
            FROM information_schema.tables WHERE table_schema = ?', [DB::connection()->getDatabaseName()]);

        return $size[0]->size_mb.' MB';
    }
}
