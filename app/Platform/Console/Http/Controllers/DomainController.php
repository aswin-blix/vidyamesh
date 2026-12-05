<?php

namespace App\Platform\Console\Http\Controllers;

use App\Platform\Console\Domains\CustomDomains;
use App\Platform\Console\Http\Requests\AddDomainRequest;
use App\Platform\Tenancy\Models\Domain;
use App\Platform\Tenancy\Models\School;
use Illuminate\Http\JsonResponse;

/** A school's own domain names (decision 72). */
class DomainController
{
    public function __construct(private readonly CustomDomains $domains) {}

    public function store(AddDomainRequest $request, string $school): JsonResponse
    {
        $row = School::on('platform')->where('ulid', $school)->firstOrFail();

        return response()->json(['data' => self::present($this->domains->add($row, (string) $request->validated('host')))], 201);
    }

    public function verify(string $host): JsonResponse
    {
        $domain = $this->find($host);
        $verified = $this->domains->verify($domain);

        return response()->json(['data' => self::present($domain->refresh()), 'meta' => ['verified' => $verified]]);
    }

    public function primary(string $host): JsonResponse
    {
        $domain = $this->find($host);
        $this->domains->makePrimary($domain);

        return response()->json(['data' => self::present($domain->refresh())]);
    }

    public function destroy(string $host): JsonResponse
    {
        $this->domains->remove($this->find($host));

        return response()->json(null, 204);
    }

    private function find(string $host): Domain
    {
        return Domain::on('platform')->where('host', strtolower($host))->whereNotNull('school_id')->firstOrFail();
    }

    /** @return array<string, mixed> */
    public static function present(Domain $domain): array
    {
        $unverified = $domain->verified_at === null;

        return [
            'host' => $domain->host,
            'kind' => $domain->kind->value,
            'primary' => $domain->is_primary,
            'verified_at' => $domain->verified_at?->toIso8601String(),
            // What the school's DNS needs, while it is not verified yet.
            'cname_target' => $unverified ? CustomDomains::target() : null,
            'txt_name' => $unverified ? CustomDomains::txtName($domain->host) : null,
            'txt_value' => $unverified ? $domain->verification_token : null,
        ];
    }
}
