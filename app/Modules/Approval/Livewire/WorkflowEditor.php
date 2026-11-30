<?php

namespace App\Modules\Approval\Livewire;

use App\Modules\Approval\Actions\SaveWorkflowDraft;
use App\Modules\Approval\ApprovalTypes;
use App\Modules\Approval\Models\ApprovalWorkflow;
use App\Modules\Rbac\Models\Permission;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Component;

/** Editor draf workflow (APR-001): jenis + scope (terkunci setelah dibuat), nama, pemisahan tugas, tahap. Disimpan sebagai draf; aktivasi oleh orang lain. */
#[Layout('components.layouts.management')]
class WorkflowEditor extends Component
{
    public ?int $workflowId = null;

    public string $transactionType = '';

    public string $name = '';

    public string $scopeType = 'company';

    public ?string $resourceType = null;

    public ?string $scopeRef = null;

    public bool $separation = true;

    /** @var list<array{position: int|string, name: string, permission: string, fallback_permission: string}> */
    public array $steps = [];

    public string $key = '';

    /** @var array{type: string, message: string, id: ?string}|null */
    public ?array $feedback = null;

    public function boot(): void
    {
        Gate::authorize('APR.configure'); // berlaku di setiap request Livewire
    }

    public function mount(?ApprovalWorkflow $workflow = null): void
    {
        $this->key = (string) Str::uuid();

        if ($workflow?->exists) {
            abort_unless($workflow->status === 'draft', 404);
            $this->workflowId = $workflow->id;
            $this->transactionType = $workflow->transaction_type;
            $this->name = $workflow->name;
            $this->scopeType = $workflow->scope_type;
            $this->resourceType = $workflow->resource_type;
            $this->scopeRef = $workflow->scope_ref !== null ? (string) $workflow->scope_ref : null;
            $this->separation = (bool) $workflow->separation_of_duties;
            $this->steps = $workflow->steps->map(fn ($s) => ['position' => $s->position, 'name' => $s->name, 'permission' => $s->permission, 'fallback_permission' => $s->fallback_permission])->all();
        } else {
            $this->steps = [['position' => 1, 'name' => '', 'permission' => '', 'fallback_permission' => 'APR.fallback']];
        }
    }

    public function addStep(): void
    {
        $last = collect($this->steps)->max(fn ($s) => (int) $s['position']) ?? 0;
        $this->steps[] = ['position' => $last + 1, 'name' => '', 'permission' => '', 'fallback_permission' => 'APR.fallback'];
    }

    public function removeStep(int $index): void
    {
        unset($this->steps[$index]);
        $this->steps = array_values($this->steps);
    }

    public function save(SaveWorkflowDraft $save)
    {
        $this->resetErrorBag();
        $workflow = $this->workflowId ? ApprovalWorkflow::query()->findOrFail($this->workflowId) : null;

        try {
            $saved = $save->handle(auth()->user(), $workflow, [
                'transaction_type' => $this->transactionType, 'name' => $this->name, 'separation_of_duties' => $this->separation,
                'scope' => ['type' => $this->scopeType, 'resource_type' => $this->resourceType, 'ref' => $this->scopeRef],
                'steps' => $this->steps,
            ], 'apr.save.'.$this->key);
        } catch (ValidationException $e) {
            $this->setErrorBag($e->validator->errors());

            return null;
        } catch (AuthorizationException $e) {
            report($e);
            $this->feedback = ['type' => 'error', 'message' => __('common.feedback.denied'), 'id' => 'REF-'.Str::upper(Str::random(8))];

            return null;
        }

        if ($saved === null) {
            $this->feedback = ['type' => 'info', 'message' => __('common.feedback.duplicate'), 'id' => null];

            return null;
        }

        session()->flash('feedback', ['type' => 'success', 'message' => __($this->workflowId ? 'apr::apr.ui.saved_ok' : 'apr::apr.ui.created_ok'), 'id' => 'TRX-'.$saved->id]);

        return $this->redirectRoute('approvals.workflows', navigate: false);
    }

    public function render()
    {
        return view('apr::livewire.workflow-editor', [
            'types' => collect(app(ApprovalTypes::class)->all())->mapWithKeys(fn ($t) => [$t => app(ApprovalTypes::class)->label($t)]),
            'permissions' => Permission::query()->orderBy('module')->orderBy('action')->pluck('key'),
            'locked' => $this->workflowId !== null,
        ])->layout('components.layouts.management', ['title' => __('apr::apr.ui.workflows'), 'breadcrumbs' => [
            ['label' => __('common.settings.title')], ['label' => __('apr::apr.ui.workflows'), 'href' => route('approvals.workflows')], ['label' => $this->name ?: __('apr::apr.ui.new_draft')],
        ]]);
    }
}
