<?php

namespace Tests\Feature;

use App\Http\Controllers\BhwReportController;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ReportExportEfficiencyTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Schema::create('user_permissions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->string('feature');
            $table->string('access');
        });
        Schema::create('system_settings', function (Blueprint $table) {
            $table->id();
            $table->string('key');
            $table->text('value')->nullable();
        });
        Schema::create('citizens', function (Blueprint $table) {
            $table->id();
            foreach (['Citizen_FName', 'Citizen_MName', 'Citizen_LName', 'Citizen_Sex', 'Citizen_BirthDate', 'Citizen_ContactNo', 'Citizen_Purok'] as $field) {
                $table->string($field)->nullable();
            }
            $table->integer('Citizen_Age')->nullable();
            $table->boolean('Citizen_Pregnant')->default(false);
            $table->unsignedBigInteger('family_id')->nullable();
            $table->unsignedBigInteger('subgroup_id')->nullable();
            $table->softDeletes();
        });
        $user = new User(['name' => 'Report tester', 'role' => 'bhw']);
        $user->id = 1;
        $this->actingAs($user);
        DB::table('user_permissions')->insert([
            ['user_id' => 1, 'feature' => 'reports', 'access' => 'read'],
            ['user_id' => 1, 'feature' => 'view_all_citizens', 'access' => 'read'],
        ]);
    }

    private function exportHtml(array $filters): string
    {
        $request = Request::create('/reports', 'GET', $filters + ['export_format' => 'pdf', 'purok' => 'all']);
        $this->app->instance('request', $request);
        $html = '';
        $pdf = \Mockery::mock(\Barryvdh\DomPDF\PDF::class);
        Pdf::shouldReceive('loadHTML')->once()->withArgs(function ($value) use (&$html) {
            $html = $value;

            return true;
        })->andReturn($pdf);
        $pdf->shouldReceive('setOption')->with('isFontSubsettingEnabled', true)->andReturnSelf();
        $pdf->shouldReceive('setPaper')->andReturnSelf();
        $pdf->shouldReceive('download')->once()->andReturn(response('%PDF-test'));

        // The database intentionally has no vaccine, supply, or health-record
        // tables: a demographic export must not query unrelated filter choices.
        app(BhwReportController::class)->index($request);

        return $html;
    }

    public function test_count_only_export_keeps_correct_totals_and_skips_individual_lists(): void
    {
        foreach (['Male', 'Female', null] as $index => $sex) {
            DB::table('citizens')->insert(['Citizen_FName' => 'Resident '.$index, 'Citizen_Sex' => $sex, 'Citizen_Purok' => 'Purok 1']);
        }
        $html = $this->exportHtml(['report_type' => 'sex_by_purok', 'count_mode_only' => '1']);
        $this->assertStringContainsString('Male and Female Counts by Purok', $html);
        $this->assertStringContainsString('<td>Purok 1</td><td>1</td><td>1</td><td>1</td>', $html);
        $this->assertStringNotContainsString('Resident 0', $html);
        $this->assertStringNotContainsString('Male and Female List per Purok', $html);
    }

    public function test_detailed_export_retains_names_instead_of_silently_switching_to_counts(): void
    {
        DB::table('citizens')->insert(['Citizen_FName' => 'Sample resident', 'Citizen_Sex' => 'Female', 'Citizen_Purok' => 'Purok 2']);
        $html = $this->exportHtml(['report_type' => 'sex_by_purok']);
        $this->assertStringContainsString('Male and Female List per Purok', $html);
        $this->assertStringContainsString('Sample resident', $html);
    }

    public function test_age_summary_preserves_all_bracket_boundaries_and_unknown_ages(): void
    {
        foreach ([0, 1, 2, 4, 5, 12, 13, 17, 18, 59, 60, 120, null, -1, 121] as $age) {
            DB::table('citizens')->insert(['Citizen_FName' => 'Age test', 'Citizen_Age' => $age, 'Citizen_Purok' => 'Purok 1']);
        }
        $html = $this->exportHtml(['report_type' => 'age_by_purok', 'count_mode_only' => '1']);
        $dom = new \DOMDocument;
        @$dom->loadHTML($html);
        $xpath = new \DOMXPath($dom);
        $cells = $xpath->query('//table[contains(@class, "report-table")]/tbody/tr[td[1]="Purok 1"]/td');
        $this->assertSame(['Purok 1', '2', '2', '2', '2', '2', '2', '3'], array_map(fn ($cell) => trim($cell->textContent), iterator_to_array($cells)));
    }
}
