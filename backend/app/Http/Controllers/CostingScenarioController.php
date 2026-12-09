<?php

namespace App\Http\Controllers;

use App\Models\CostingScenario;
use App\Models\Invoice;
use App\Support\Costing;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

// Master prompt section 15: the Costing Calculator, with scenarios saved to projects. CEO and Admin only.
class CostingScenarioController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Invoice::class);
        $data = $request->validate(['project_id' => ['nullable', 'integer']]);

        $rows = CostingScenario::query()->with('project:id,name')
            ->when($data['project_id'] ?? null, fn ($q, $id) => $q->where('project_id', $id))
            ->orderByDesc('updated_at')->orderByDesc('id')->limit(100)->get();

        return response()->json(['data' => $rows->map(fn (CostingScenario $s) => $this->present($s))]);
    }

    /** Computes without saving, so the browser and server always agree on the figures. */
    public function preview(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Invoice::class);
        $data = $request->validate($this->rules(preview: true));

        return response()->json(['data' => $this->compute($data)]);
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize('create', Invoice::class);
        $data = $request->validate($this->rules());
        $result = $this->compute($data);
        $scenario = CostingScenario::create($this->attributes($data, $result) + ['created_by' => $request->user()->id]);

        return response()->json(['data' => $this->present($scenario->load('project:id,name'))], Response::HTTP_CREATED);
    }

    public function update(Request $request, CostingScenario $scenario): JsonResponse
    {
        $this->authorize('update', Invoice::class);
        $data = $request->validate($this->rules());
        $scenario->update($this->attributes($data, $this->compute($data)));

        return response()->json(['data' => $this->present($scenario->load('project:id,name'))]);
    }

    public function destroy(CostingScenario $scenario): Response
    {
        $this->authorize('delete', Invoice::class);
        $scenario->delete();

        return response()->noContent();
    }

    /** @return array<string, mixed> */
    private function rules(bool $preview = false): array
    {
        return [
            'name' => [$preview ? 'nullable' : 'required', 'string', 'max:150'],
            'project_id' => ['nullable', 'integer', Rule::exists('projects', 'id')],
            'lines' => ['present', 'array', 'max:200'],
            'lines.*.section' => ['required', Rule::in(Costing::SECTIONS)],
            'lines.*.description' => ['nullable', 'string', 'max:150'],
            'lines.*.quantity' => ['required', 'numeric', 'min:0', 'max:1000000', 'decimal:0,2'],
            'lines.*.unit_cost_sen' => ['required', 'integer', 'min:0', 'max:100000000000'],
            'contingency_pct' => ['required', 'numeric', 'min:0', 'max:100'],
            'target_margin_pct' => ['required', 'numeric', 'min:0', 'max:95'],
            'quoted_price_sen' => ['nullable', 'integer', 'min:0', 'max:100000000000'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ];
    }

    /** @param array<string, mixed> $data */
    private function compute(array $data): array
    {
        return Costing::compute($data['lines'], (float) $data['contingency_pct'], (float) $data['target_margin_pct'], isset($data['quoted_price_sen']) ? (int) $data['quoted_price_sen'] : null);
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $result
     * @return array<string, mixed>
     */
    private function attributes(array $data, array $result): array
    {
        return [
            'name' => $data['name'],
            'project_id' => $data['project_id'] ?? null,
            'lines' => array_values($data['lines']),
            'contingency_pct' => $data['contingency_pct'],
            'target_margin_pct' => $data['target_margin_pct'],
            'quoted_price_sen' => $data['quoted_price_sen'] ?? null,
            'total_cost_sen' => $result['total_cost_sen'],
            'recommended_price_sen' => $result['recommended_price_sen'],
            'notes' => $data['notes'] ?? null,
        ];
    }

    /** @return array<string, mixed> */
    private function present(CostingScenario $s): array
    {
        return [
            'id' => $s->id,
            'name' => $s->name,
            'project' => $s->project ? ['id' => $s->project->id, 'name' => $s->project->name] : null,
            'lines' => $s->lines,
            'contingency_pct' => (float) $s->contingency_pct,
            'target_margin_pct' => (float) $s->target_margin_pct,
            'quoted_price_sen' => $s->quoted_price_sen,
            'notes' => $s->notes,
            'result' => Costing::compute($s->lines, (float) $s->contingency_pct, (float) $s->target_margin_pct, $s->quoted_price_sen),
            'updated_at' => $s->updated_at?->utc()->format('Y-m-d\TH:i:s\Z'),
        ];
    }
}
