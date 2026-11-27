<?php

declare(strict_types=1);

namespace WPConcierge\WPCloud\Api;

use JsonException;
use WPConcierge\WPCloud\Http\ApiResponse;

use function json_encode;

use const JSON_THROW_ON_ERROR;
use const JSON_UNESCAPED_SLASHES;

/**
 * Edge Rules tag — manage a site's edge rules (redirects, blocks and other
 * managed rules evaluated at the edge), optionally scoped to one domain, and
 * read the catalog of available rule keys.
 *
 * Edge Rules is a WP Cloud closed beta. Its methods and parameters may change
 * in a minor release. A client that is not enabled for the beta gets a 403
 * ({@see \WPConcierge\WPCloud\Exceptions\ForbiddenException}).
 *
 * `rule_definition` and `operations` are sent as JSON strings inside the form
 * body (measured 2026-11-26/27). Callers pass PHP arrays; use `new stdClass()`
 * for an empty JSON object `{}`. A definition read back from the API decodes
 * `{}` as `[]`, so re-sending it unchanged sends `[]`.
 *
 * Write methods return `data.response_ticket`; poll it with
 * {@see AtomicApi::responseTickets()}.
 *
 * A `$rule` argument is a rule id or a rule name; an all-numeric value is read
 * as an id.
 *
 * @see https://wp.cloud/docs/api/tags/edge-rules.md
 */
final class EdgeRules extends Resource
{
    /**
     * List a site's edge rules.
     *
     * GET /site-edge-rules/{site}/rules
     *
     * @param string|null $scope  One of: all, client, site, domain.
     * @param string|null $verify One of: cached, bypass, skip.
     * @param string|null $sort   One of: order, updated.
     */
    public function list(
        string $site,
        ?string $scope = null,
        ?string $domain = null,
        ?string $phase = null,
        ?bool $includeManaged = null,
        ?string $verify = null,
        ?string $sort = null,
    ): ApiResponse {
        return $this->api->get($this->rulesPath($site), $this->withoutNulls([
            'scope'           => $scope,
            'domain'          => $domain,
            'phase'           => $phase,
            'include_managed' => $this->managed($includeManaged),
            'verify'          => $verify,
            'sort'            => $sort,
        ]));
    }

    /**
     * List the edge rules for one of a site's domains.
     *
     * GET /site-edge-rules/{site}/domains/{domain}/rules
     *
     * @param string|null $verify One of: cached, bypass, skip.
     * @param string|null $sort   One of: order, updated.
     */
    public function listForDomain(
        string $site,
        string $domain,
        ?string $phase = null,
        ?bool $includeManaged = null,
        ?string $verify = null,
        ?string $sort = null,
    ): ApiResponse {
        return $this->api->get($this->domainRulesPath($site, $domain), $this->withoutNulls([
            'phase'           => $phase,
            'include_managed' => $this->managed($includeManaged),
            'verify'          => $verify,
            'sort'            => $sort,
        ]));
    }

    /**
     * Get one edge rule by id or name.
     *
     * GET /site-edge-rules/{site}/rules/{rule}
     *
     * @param string|null $scope  One of: site, domain.
     * @param string|null $verify One of: cached, bypass, skip.
     */
    public function get(
        string $site,
        int|string $rule,
        ?string $scope = null,
        ?string $domain = null,
        ?bool $includeManaged = null,
        ?string $verify = null,
    ): ApiResponse {
        return $this->api->get($this->rulesPath($site, (string) $rule), $this->withoutNulls([
            'scope'           => $scope,
            'domain'          => $domain,
            'include_managed' => $this->managed($includeManaged),
            'verify'          => $verify,
        ]));
    }

    /**
     * Add an edge rule to a site.
     *
     * POST /site-edge-rules/{site}/rules/add
     *
     * @param array<string, mixed> $ruleDefinition Sent as a JSON string.
     * @param string|null          $scope          One of: site, domain.
     * @throws JsonException When the definition cannot be encoded; nothing is sent.
     */
    public function add(
        string $site,
        string $ruleKey,
        string $ruleName,
        array $ruleDefinition,
        ?string $scope = null,
        ?string $domainName = null,
        ?int $ruleOrder = null,
        ?string $description = null,
    ): ApiResponse {
        $definition = $this->json($ruleDefinition);

        return $this->api->post($this->rulesPath($site, 'add'), $this->withoutNulls([
            'rule_key'        => $ruleKey,
            'rule_name'       => $ruleName,
            'rule_definition' => $definition,
            'scope'           => $scope,
            'domain_name'     => $domainName,
            'rule_order'      => $ruleOrder,
            'description'     => $description,
        ]));
    }

    /**
     * Add an edge rule to one of a site's domains.
     *
     * POST /site-edge-rules/{site}/domains/{domain}/rules/add
     *
     * @param array<string, mixed> $ruleDefinition Sent as a JSON string.
     * @throws JsonException When the definition cannot be encoded; nothing is sent.
     */
    public function addForDomain(
        string $site,
        string $domain,
        string $ruleKey,
        string $ruleName,
        array $ruleDefinition,
        ?int $ruleOrder = null,
        ?string $description = null,
    ): ApiResponse {
        $definition = $this->json($ruleDefinition);

        return $this->api->post($this->domainRulesPath($site, $domain, 'add'), $this->withoutNulls([
            'rule_key'        => $ruleKey,
            'rule_name'       => $ruleName,
            'rule_definition' => $definition,
            'rule_order'      => $ruleOrder,
            'description'     => $description,
        ]));
    }

    /**
     * Validate an edge rule definition without saving it.
     *
     * POST /site-edge-rules/{site}/rules/validate
     *
     * An invalid definition is rejected with a 400, thrown as
     * {@see \WPConcierge\WPCloud\Exceptions\BadRequestException}; the field
     * errors are in its `getData()`.
     *
     * @param array<string, mixed> $ruleDefinition Sent as a JSON string.
     * @param string|null          $scope          One of: site, domain.
     * @throws JsonException When the definition cannot be encoded; nothing is sent.
     */
    public function validate(
        string $site,
        string $ruleKey,
        array $ruleDefinition,
        ?string $scope = null,
        ?string $domainName = null,
    ): ApiResponse {
        $definition = $this->json($ruleDefinition);

        return $this->api->post($this->rulesPath($site, 'validate'), $this->withoutNulls([
            'rule_key'        => $ruleKey,
            'rule_definition' => $definition,
            'scope'           => $scope,
            'domain_name'     => $domainName,
        ]));
    }

    /**
     * Apply several edge rule operations to a site in one request.
     *
     * POST /site-edge-rules/{site}/rules/bulk
     *
     * Items are accepted or rejected one by one. When none is accepted the
     * API answers 400, thrown as
     * {@see \WPConcierge\WPCloud\Exceptions\BadRequestException}; a batch that
     * would exceed the rule quota is rejected whole with 409 `quota_exceeded`,
     * thrown as {@see \WPConcierge\WPCloud\Exceptions\ConflictException}. Either
     * way the per-item `results` are in the exception's `getData()`.
     *
     * @param list<array<string, mixed>> $operations Sent as a JSON string.
     * @throws JsonException When the operations cannot be encoded; nothing is sent.
     */
    public function bulk(string $site, array $operations): ApiResponse
    {
        $encoded = $this->json($operations);

        return $this->api->post($this->rulesPath($site, 'bulk'), ['operations' => $encoded]);
    }

    /**
     * Apply several edge rule operations to one of a site's domains in one
     * request.
     *
     * POST /site-edge-rules/{site}/domains/{domain}/rules/bulk
     *
     * Rejections are thrown as for {@see self::bulk()}. An item whose `scope`
     * or `domain_name` conflicts with the pinned domain is rejected
     * (`invalid_scope` / `invalid_domain`).
     *
     * @param list<array<string, mixed>> $operations Sent as a JSON string.
     * @throws JsonException When the operations cannot be encoded; nothing is sent.
     */
    public function bulkForDomain(string $site, string $domain, array $operations): ApiResponse
    {
        $encoded = $this->json($operations);

        return $this->api->post($this->domainRulesPath($site, $domain, 'bulk'), ['operations' => $encoded]);
    }

    /**
     * Update an edge rule. Only the fields given are sent.
     *
     * POST /site-edge-rules/{site}/rules/{rule}/update
     *
     * @param array<string, mixed>|null $ruleDefinition Sent as a JSON string.
     * @param string|null               $desiredState   One of: enabled, disabled.
     * @throws JsonException When the definition cannot be encoded; nothing is sent.
     */
    public function update(
        string $site,
        int|string $rule,
        ?array $ruleDefinition = null,
        ?string $desiredState = null,
        ?int $ruleOrder = null,
        ?string $description = null,
    ): ApiResponse {
        $definition = $ruleDefinition === null ? null : $this->json($ruleDefinition);

        return $this->api->post($this->rulesPath($site, (string) $rule, 'update'), $this->withoutNulls([
            'rule_definition' => $definition,
            'desired_state'   => $desiredState,
            'rule_order'      => $ruleOrder,
            'description'     => $description,
        ]));
    }

    /**
     * Delete an edge rule.
     *
     * POST /site-edge-rules/{site}/rules/{rule}/delete
     */
    public function delete(string $site, int|string $rule): ApiResponse
    {
        return $this->api->post($this->rulesPath($site, (string) $rule, 'delete'));
    }

    /**
     * Enable an edge rule.
     *
     * POST /site-edge-rules/{site}/rules/{rule}/enable
     */
    public function enable(string $site, int|string $rule): ApiResponse
    {
        return $this->api->post($this->rulesPath($site, (string) $rule, 'enable'));
    }

    /**
     * Disable an edge rule.
     *
     * POST /site-edge-rules/{site}/rules/{rule}/disable
     */
    public function disable(string $site, int|string $rule): ApiResponse
    {
        return $this->api->post($this->rulesPath($site, (string) $rule, 'disable'));
    }

    /**
     * Suspend all of a site's edge rules.
     *
     * POST /site-edge-rules/{site}/rules/suspend-all
     */
    public function suspendAll(string $site): ApiResponse
    {
        return $this->api->post($this->rulesPath($site, 'suspend-all'));
    }

    /**
     * Restore all of a site's suspended edge rules.
     *
     * POST /site-edge-rules/{site}/rules/restore-all
     */
    public function restoreAll(string $site): ApiResponse
    {
        return $this->api->post($this->rulesPath($site, 'restore-all'));
    }

    /**
     * Get the catalog of available edge rule keys.
     *
     * GET /edge-rule-catalog
     *
     * @param string|null $scope One of: site, domain.
     */
    public function catalog(?string $scope = null): ApiResponse
    {
        return $this->api->get($this->path('edge-rule-catalog'), $this->withoutNulls(['scope' => $scope]));
    }

    private function rulesPath(string $site, string ...$segments): string
    {
        return $this->path('site-edge-rules', $site, 'rules', ...$segments);
    }

    private function domainRulesPath(string $site, string $domain, string ...$segments): string
    {
        return $this->path('site-edge-rules', $site, 'domains', $domain, 'rules', ...$segments);
    }

    /**
     * Render `include_managed` as `1`/`0`, or null when not given.
     */
    private function managed(?bool $includeManaged): ?int
    {
        if ($includeManaged === null) {
            return null;
        }

        return $includeManaged ? 1 : 0;
    }

    /**
     * Drop null fields, keeping falsy values such as `0` and `''`.
     *
     * @param array<string, scalar|null> $fields
     * @return array<string, scalar>
     */
    private function withoutNulls(array $fields): array
    {
        $kept = [];

        foreach ($fields as $key => $value) {
            if ($value !== null) {
                $kept[$key] = $value;
            }
        }

        return $kept;
    }

    /**
     * @param array<array-key, mixed> $value
     * @throws JsonException
     */
    private function json(array $value): string
    {
        return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
    }
}
