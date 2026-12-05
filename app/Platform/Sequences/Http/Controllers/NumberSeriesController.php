<?php

namespace App\Platform\Sequences\Http\Controllers;

use App\Platform\Sequences\Actions\AdvanceCounter;
use App\Platform\Sequences\Actions\UpdateSeries;
use App\Platform\Sequences\Http\Requests\AdvanceCounterRequest;
use App\Platform\Sequences\Http\Requests\UpdateSeriesRequest;
use App\Platform\Sequences\Http\Resources\NumberSeriesResource;
use App\Platform\Sequences\Models\NumberSequence;
use App\Platform\Sequences\Sequences;
use App\Platform\Sequences\SeriesDefinition;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use InvalidArgumentException;

/** The number series of this school. Legal-entity series arrive with legal entities. */
class NumberSeriesController
{
    public function __construct(private readonly Sequences $sequences) {}

    public function index(): AnonymousResourceCollection
    {
        // A handful of series per school: one small query each.
        $rows = collect(Sequences::definitions())->map(fn ($definition) => new NumberSeriesResource(
            $this->sequences->series($definition->key),
            $definition,
            $this->countersOf($definition->key),
        ));

        return NumberSeriesResource::collection($rows->values());
    }

    public function update(UpdateSeriesRequest $request, string $key, UpdateSeries $action): NumberSeriesResource
    {
        $definition = $this->definitionOr404($key);
        /** @var array{prefix: ?string, suffix: ?string, padding: int, reset_rule: string, next_value?: int} $data */
        $data = $request->validated();
        $series = $action->handle($key, $data);

        return new NumberSeriesResource($series, $definition, $this->countersOf($key));
    }

    public function advance(AdvanceCounterRequest $request, string $key, string $period, AdvanceCounter $action): NumberSeriesResource
    {
        $definition = $this->definitionOr404($key);
        $counter = NumberSequence::query()
            ->where('key', $key)->whereNull('legal_entity_id')
            ->where('period_key', '<>', NumberSequence::SERIES)->where('period_key', $period)
            ->firstOrFail();

        $action->handle($counter, $request->integer('next_value'));

        return new NumberSeriesResource($this->sequences->series($key), $definition, $this->countersOf($key));
    }

    /** @return array<int, NumberSequence> */
    private function countersOf(string $key): array
    {
        return NumberSequence::query()
            ->where('key', $key)->whereNull('legal_entity_id')->where('period_key', '<>', NumberSequence::SERIES)
            ->orderByDesc('period_key')->get()->all();
    }

    private function definitionOr404(string $key): SeriesDefinition
    {
        try {
            return Sequences::definition($key);
        } catch (InvalidArgumentException) {
            abort(404);
        }
    }
}
