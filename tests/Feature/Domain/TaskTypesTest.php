<?php

namespace Tests\Feature\Domain;

use App\Domain\Delivery\Enums\DeliverableStatus;
use App\Domain\Delivery\Enums\TaskAudience;
use App\Domain\Delivery\Enums\TaskKind;
use App\Domain\Delivery\Models\Task;
use App\Domain\Delivery\Models\TaskTemplate;
use App\Domain\Delivery\Support\TaskTypes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TaskTypesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('task_templates')->delete();
        TaskTemplate::create(['name_en' => 'Adjustments', 'name_es' => 'Ajustes', 'sort' => 1]);
        TaskTemplate::create(['name_en' => 'Client adjustments', 'name_es' => 'Ajustes cliente', 'audience' => 'client', 'sort' => 2]);
        TaskTemplate::create(['name_en' => 'Send correction', 'name_es' => 'Enviar corrección', 'sort' => 3]);
        TaskTemplate::create(['name_en' => 'Prepare production files', 'name_es' => 'Poner en alta', 'audience' => 'production', 'sort' => 4]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function task(array $attributes): Task
    {
        return Task::factory()->create($attributes);
    }

    public function test_the_type_is_the_template_the_title_starts_with_ignoring_case_and_accents_longest_first(): void
    {
        $types = app(TaskTypes::class);
        $correction = $this->task(['title' => 'ENVIAR CORRECCION: flyer']);
        $clientRound = $this->task(['title' => 'Ajustes  cliente v2']);
        $plainRound = $this->task(['title' => 'ajustes de color']);

        app()->setLocale('en');
        $this->assertSame('Send correction', $types->typeOf($correction));
        $this->assertSame('Client adjustments', $types->typeOf($clientRound), 'The longer template name wins.');
        $this->assertSame('Adjustments', $types->typeOf($plainRound));

        app()->setLocale('es');
        $this->assertSame('Enviar corrección', $types->typeOf($correction));
    }

    public function test_without_a_template_the_type_falls_back_to_the_legacy_type_then_the_alert_then_the_gate(): void
    {
        app()->setLocale('en');
        $types = app(TaskTypes::class);

        $this->assertSame('Prepare production files', $types->typeOf($this->task(['title' => 'Logo', 'type' => 'PONER EN ALTA'])), 'A legacy type that names a template counts as that template.');
        $this->assertSame('Revision interna', $types->typeOf($this->task(['title' => 'Logo', 'type' => 'REVISION INTERNA'])));
        $this->assertSame('Reviewer follow-up', $types->typeOf($this->task(['title' => 'Escribir a Camila', 'title_key' => 'enums.alert_kind.reviewer_follow_up'])));
        $this->assertSame(TaskKind::GATE_CUSTOM->label(), $types->typeOf($this->task(['title' => 'Check with print shop', 'kind' => TaskKind::GATE_CUSTOM, 'advances_to' => DeliverableStatus::PRODUCTION_QUEUE])));
        $this->assertNull($types->typeOf($this->task(['title' => 'Draw three logo options', 'type' => 'SUBTAREA'])), 'Free work has no type.');
    }

    public function test_who_a_task_is_for_comes_from_its_gate_template_alert_or_legacy_category(): void
    {
        $types = app(TaskTypes::class);

        $this->assertSame(TaskAudience::REVIEWER, $types->audienceOf($this->task(['title' => 'Ajustes cliente', 'kind' => TaskKind::GATE_CUSTOM, 'advances_to' => DeliverableStatus::INTERNAL_REVIEW])), 'Where a gate leads beats its template.');
        $this->assertSame(TaskAudience::CLIENT, $types->audienceOf($this->task(['title' => 'Proof', 'kind' => TaskKind::GATE_SEND_PROOF, 'advances_to' => DeliverableStatus::CLIENT_REVIEW])));
        $this->assertSame(TaskAudience::PRODUCTION, $types->audienceOf($this->task(['title' => 'Files', 'kind' => TaskKind::GATE_PREPARE_PRODUCTION_FILES, 'advances_to' => DeliverableStatus::READY_FOR_PRODUCTION])));
        $this->assertSame(TaskAudience::CLIENT, $types->audienceOf($this->task(['title' => 'Ajustes cliente: logo'])));
        $this->assertSame(TaskAudience::PRODUCTION, $types->audienceOf($this->task(['title' => 'Poner en alta: BUSINESS CARDS'])));
        $this->assertSame(TaskAudience::REVIEWER, $types->audienceOf($this->task(['title' => 'x', 'title_key' => 'enums.alert_kind.reviewer_follow_up'])));
        $this->assertSame(TaskAudience::CLIENT, $types->audienceOf($this->task(['title' => 'x', 'title_key' => 'enums.alert_kind.welcome_email'])));
        $this->assertSame(TaskAudience::REVIEWER, $types->audienceOf($this->task(['title' => 'Old one', 'category' => 'camila_adjustments'])));
        $this->assertSame(TaskAudience::DESIGN, $types->audienceOf($this->task(['title' => 'Ajustes de color'])), 'A template without an audience is design work.');
        $this->assertSame(TaskAudience::DESIGN, $types->audienceOf($this->task(['title' => 'Draw three logo options'])));
    }

    public function test_templates_load_once_per_request(): void
    {
        $types = app(TaskTypes::class);
        $tasks = collect(range(1, 5))->map(fn (int $i): Task => $this->task(['title' => 'Poner en alta '.$i]));

        DB::flushQueryLog();
        DB::enableQueryLog();
        $tasks->each(fn (Task $task) => [$types->typeOf($task), $types->audienceOf($task)]);
        $queries = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertSame(1, $queries);
    }
}
