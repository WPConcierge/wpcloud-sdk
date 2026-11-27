<?php

declare(strict_types=1);

namespace WPConcierge\WPCloud\Tests\Api;

use Closure;
use JsonException;
use PHPUnit\Framework\Attributes\DataProvider;
use stdClass;
use WPConcierge\WPCloud\Api\EdgeRules;
use WPConcierge\WPCloud\Tests\ApiTestCase;

use function parse_str;

final class EdgeRulesTest extends ApiTestCase
{
    private const DEF_JSON = '{"version":1,"input":{"target_url":"https://new.example.com{{http.path}}","conditions":[{"field":"http.host","op":"eq","value":"old.example.com"},{"field":"http.path","op":"starts_with","value":"/assets/"}]}}';

    public function testListBare(): void
    {
        (new EdgeRules($this->client()))->list('my-site');

        $this->assertGet('site-edge-rules/my-site/rules');
    }

    public function testListAllFilters(): void
    {
        (new EdgeRules($this->client()))->list(
            'my-site',
            scope: 'domain',
            domain: 'shop.example.com',
            phase: 'security',
            includeManaged: true,
            verify: 'bypass',
            sort: 'updated',
        );

        $this->assertGet('site-edge-rules/my-site/rules?scope=domain&domain=shop.example.com&phase=security&include_managed=1&verify=bypass&sort=updated');
    }

    public function testListIncludeManagedFalse(): void
    {
        (new EdgeRules($this->client()))->list('my-site', includeManaged: false);

        $this->assertGet('site-edge-rules/my-site/rules?include_managed=0');
    }

    public function testListForDomain(): void
    {
        (new EdgeRules($this->client()))->listForDomain('my-site', 'shop.example.com', phase: 'security');

        $this->assertGet('site-edge-rules/my-site/domains/shop.example.com/rules?phase=security');
    }

    public function testListForDomainEncodesPathSegments(): void
    {
        (new EdgeRules($this->client()))->listForDomain('ac/me', 'a b.example');

        $this->assertGet('site-edge-rules/ac%2Fme/domains/a%20b.example/rules');
    }

    public function testGetById(): void
    {
        (new EdgeRules($this->client()))->get('my-site', 18391);

        $this->assertGet('site-edge-rules/my-site/rules/18391');
    }

    public function testGetEncodesPathSegments(): void
    {
        (new EdgeRules($this->client()))->get('my site', 'block/wp login');

        $this->assertGet('site-edge-rules/my%20site/rules/block%2Fwp%20login');
    }

    public function testGetAllQuery(): void
    {
        (new EdgeRules($this->client()))->get(
            'my-site',
            'block-crawlers',
            scope: 'domain',
            domain: 'shop.example.com',
            includeManaged: false,
            verify: 'skip',
        );

        $this->assertGet('site-edge-rules/my-site/rules/block-crawlers?scope=domain&domain=shop.example.com&include_managed=0&verify=skip');
    }

    public function testAddAllFields(): void
    {
        (new EdgeRules($this->client()))->add(
            'my-site',
            'managed.redirect',
            'assets-to-new',
            $this->definition(),
            scope: 'site',
            ruleOrder: 7,
            description: 'Move assets',
        );

        $this->assertPost('site-edge-rules/my-site/rules/add');
        self::assertSame([
            'rule_key'        => 'managed.redirect',
            'rule_name'       => 'assets-to-new',
            'rule_definition' => self::DEF_JSON,
            'scope'           => 'site',
            'rule_order'      => '7',
            'description'     => 'Move assets',
        ], $this->bodyFields());
    }

    public function testAddRequiredOnly(): void
    {
        (new EdgeRules($this->client()))->add('my-site', 'managed.block_ai_crawlers', 'block-crawlers', ['version' => 1]);

        $this->assertPost('site-edge-rules/my-site/rules/add');
        self::assertSame([
            'rule_key'        => 'managed.block_ai_crawlers',
            'rule_name'       => 'block-crawlers',
            'rule_definition' => '{"version":1}',
        ], $this->bodyFields());
    }

    public function testAddSendsRuleOrderZero(): void
    {
        (new EdgeRules($this->client()))->add('my-site', 'managed.block_ai_crawlers', 'block-crawlers', ['version' => 1], ruleOrder: 0);

        $this->assertPost('site-edge-rules/my-site/rules/add');
        self::assertSame([
            'rule_key'        => 'managed.block_ai_crawlers',
            'rule_name'       => 'block-crawlers',
            'rule_definition' => '{"version":1}',
            'rule_order'      => '0',
        ], $this->bodyFields());
    }

    public function testAddWithInvalidUtf8ThrowsBeforeSending(): void
    {
        $rules = new EdgeRules($this->client());

        try {
            $rules->add('my-site', 'managed.block_ai_crawlers', 'block-crawlers', ['version' => 1, 'input' => ['v' => "\xB1\x31"]]);
            self::fail('Expected a JsonException for an invalid UTF-8 rule definition.');
        } catch (JsonException) {
            // Expected.
        }

        self::assertNull($this->captured, 'No request should be sent when the definition cannot be encoded.');
    }

    public function testAddForDomain(): void
    {
        (new EdgeRules($this->client()))->addForDomain(
            'my-site',
            'shop.example.com',
            'managed.redirect',
            'assets-to-new',
            $this->definition(),
            ruleOrder: 2,
        );

        $this->assertPost('site-edge-rules/my-site/domains/shop.example.com/rules/add');
        self::assertSame([
            'rule_key'        => 'managed.redirect',
            'rule_name'       => 'assets-to-new',
            'rule_definition' => self::DEF_JSON,
            'rule_order'      => '2',
        ], $this->bodyFields());
    }

    public function testValidate(): void
    {
        (new EdgeRules($this->client()))->validate(
            'my-site',
            'managed.block_ai_crawlers',
            ['version' => 1, 'input' => new stdClass()],
            'domain',
            'shop.example.com',
        );

        $this->assertPost('site-edge-rules/my-site/rules/validate');
        self::assertSame([
            'rule_key'        => 'managed.block_ai_crawlers',
            'rule_definition' => '{"version":1,"input":{}}',
            'scope'           => 'domain',
            'domain_name'     => 'shop.example.com',
        ], $this->bodyFields());
    }

    public function testBulk(): void
    {
        (new EdgeRules($this->client()))->bulk('my-site', [
            [
                'op'              => 'create',
                'rule_name'       => 'assets-to-new',
                'rule_key'        => 'managed.redirect',
                'rule_definition' => $this->definition(),
                'rule_order'      => 7,
            ],
            ['op' => 'delete', 'rule' => 18391],
        ]);

        $this->assertPost('site-edge-rules/my-site/rules/bulk');
        self::assertSame([
            'operations' => '[{"op":"create","rule_name":"assets-to-new","rule_key":"managed.redirect","rule_definition":' . self::DEF_JSON . ',"rule_order":7},{"op":"delete","rule":18391}]',
        ], $this->bodyFields());
    }

    public function testBulkForDomain(): void
    {
        (new EdgeRules($this->client()))->bulkForDomain('my-site', 'shop.example.com', [
            ['op' => 'delete', 'rule' => 'old-rule'],
        ]);

        $this->assertPost('site-edge-rules/my-site/domains/shop.example.com/rules/bulk');
        self::assertSame([
            'operations' => '[{"op":"delete","rule":"old-rule"}]',
        ], $this->bodyFields());
    }

    public function testUpdateOneField(): void
    {
        (new EdgeRules($this->client()))->update('my-site', 18391, desiredState: 'disabled');

        $this->assertPost('site-edge-rules/my-site/rules/18391/update');
        self::assertSame(['desired_state' => 'disabled'], $this->bodyFields());
    }

    public function testUpdateAllFields(): void
    {
        (new EdgeRules($this->client()))->update('my-site', 'assets-to-new', $this->definition(), 'enabled', 3, 'Moved');

        $this->assertPost('site-edge-rules/my-site/rules/assets-to-new/update');
        self::assertSame([
            'rule_definition' => self::DEF_JSON,
            'desired_state'   => 'enabled',
            'rule_order'      => '3',
            'description'     => 'Moved',
        ], $this->bodyFields());
    }

    public function testUpdateWithNoFieldsSendsNoBody(): void
    {
        (new EdgeRules($this->client()))->update('my-site', 18391);

        $this->assertPost('site-edge-rules/my-site/rules/18391/update');
        $this->assertNoBody();
    }

    /**
     * @return array<string, array{string, int|string}>
     */
    public static function ruleActionProvider(): array
    {
        return [
            'delete by id'    => ['delete', 18391],
            'delete by name'  => ['delete', 'block-crawlers'],
            'enable by id'    => ['enable', 18391],
            'enable by name'  => ['enable', 'block-crawlers'],
            'disable by id'   => ['disable', 18391],
            'disable by name' => ['disable', 'block-crawlers'],
        ];
    }

    #[DataProvider('ruleActionProvider')]
    public function testRuleActionPostsWithoutBody(string $action, int|string $rule): void
    {
        (new EdgeRules($this->client()))->{$action}('my-site', $rule);

        $this->assertPost('site-edge-rules/my-site/rules/' . $rule . '/' . $action);
        $this->assertNoBody();
    }

    public function testSuspendAll(): void
    {
        (new EdgeRules($this->client()))->suspendAll('my-site');

        $this->assertPost('site-edge-rules/my-site/rules/suspend-all');
        $this->assertNoBody();
    }

    public function testRestoreAll(): void
    {
        (new EdgeRules($this->client()))->restoreAll('my-site');

        $this->assertPost('site-edge-rules/my-site/rules/restore-all');
        $this->assertNoBody();
    }

    /**
     * Each write method called with a site, rule and domain that need
     * URL-encoding, and the exact path it must POST to.
     *
     * @return array<string, array{Closure(EdgeRules): mixed, string}>
     */
    public static function encodedWriteProvider(): array
    {
        return [
            'add'           => [
                static fn (EdgeRules $r): mixed => $r->add('ac/me', 'managed.redirect', 'r', ['version' => 1]),
                'site-edge-rules/ac%2Fme/rules/add',
            ],
            'addForDomain'  => [
                static fn (EdgeRules $r): mixed => $r->addForDomain('ac/me', 'x y.example', 'managed.redirect', 'r', ['version' => 1]),
                'site-edge-rules/ac%2Fme/domains/x%20y.example/rules/add',
            ],
            'validate'      => [
                static fn (EdgeRules $r): mixed => $r->validate('ac/me', 'managed.redirect', ['version' => 1]),
                'site-edge-rules/ac%2Fme/rules/validate',
            ],
            'bulk'          => [
                static fn (EdgeRules $r): mixed => $r->bulk('ac/me', [['op' => 'delete', 'rule' => 'r']]),
                'site-edge-rules/ac%2Fme/rules/bulk',
            ],
            'bulkForDomain' => [
                static fn (EdgeRules $r): mixed => $r->bulkForDomain('ac/me', 'x y.example', [['op' => 'delete', 'rule' => 'r']]),
                'site-edge-rules/ac%2Fme/domains/x%20y.example/rules/bulk',
            ],
            'update'        => [
                static fn (EdgeRules $r): mixed => $r->update('ac/me', 'a/b c', desiredState: 'enabled'),
                'site-edge-rules/ac%2Fme/rules/a%2Fb%20c/update',
            ],
            'delete'        => [
                static fn (EdgeRules $r): mixed => $r->delete('ac/me', 'a/b c'),
                'site-edge-rules/ac%2Fme/rules/a%2Fb%20c/delete',
            ],
            'enable'        => [
                static fn (EdgeRules $r): mixed => $r->enable('ac/me', 'a/b c'),
                'site-edge-rules/ac%2Fme/rules/a%2Fb%20c/enable',
            ],
            'disable'       => [
                static fn (EdgeRules $r): mixed => $r->disable('ac/me', 'a/b c'),
                'site-edge-rules/ac%2Fme/rules/a%2Fb%20c/disable',
            ],
            'suspendAll'    => [
                static fn (EdgeRules $r): mixed => $r->suspendAll('ac/me'),
                'site-edge-rules/ac%2Fme/rules/suspend-all',
            ],
            'restoreAll'    => [
                static fn (EdgeRules $r): mixed => $r->restoreAll('ac/me'),
                'site-edge-rules/ac%2Fme/rules/restore-all',
            ],
        ];
    }

    /**
     * @param Closure(EdgeRules): mixed $call
     */
    #[DataProvider('encodedWriteProvider')]
    public function testWriteMethodsEncodePathSegments(Closure $call, string $path): void
    {
        $call(new EdgeRules($this->client()));

        $this->assertPost($path);
    }

    public function testAddWithDomainScope(): void
    {
        (new EdgeRules($this->client()))->add(
            'my-site',
            'managed.block_ai_crawlers',
            'block-crawlers',
            ['version' => 1],
            scope: 'domain',
            domainName: 'shop.example.com',
        );

        $this->assertPost('site-edge-rules/my-site/rules/add');
        self::assertSame([
            'rule_key'        => 'managed.block_ai_crawlers',
            'rule_name'       => 'block-crawlers',
            'rule_definition' => '{"version":1}',
            'scope'           => 'domain',
            'domain_name'     => 'shop.example.com',
        ], $this->bodyFields());
    }

    public function testAddForDomainWithDescription(): void
    {
        (new EdgeRules($this->client()))->addForDomain(
            'my-site',
            'shop.example.com',
            'managed.block_ai_crawlers',
            'block-crawlers',
            ['version' => 1],
            description: 'Block crawlers',
        );

        $this->assertPost('site-edge-rules/my-site/domains/shop.example.com/rules/add');
        self::assertSame([
            'rule_key'        => 'managed.block_ai_crawlers',
            'rule_name'       => 'block-crawlers',
            'rule_definition' => '{"version":1}',
            'description'     => 'Block crawlers',
        ], $this->bodyFields());
    }

    public function testListForDomainAllFilters(): void
    {
        (new EdgeRules($this->client()))->listForDomain(
            'my-site',
            'shop.example.com',
            phase: 'security',
            includeManaged: false,
            verify: 'cached',
            sort: 'order',
        );

        $this->assertGet('site-edge-rules/my-site/domains/shop.example.com/rules?phase=security&include_managed=0&verify=cached&sort=order');
    }

    /**
     * Each JSON-encoding write method given a definition holding invalid UTF-8.
     *
     * @return array<string, array{Closure(EdgeRules): mixed}>
     */
    public static function invalidJsonProvider(): array
    {
        $bad = ['version' => 1, 'input' => ['v' => "\xB1\x31"]];

        return [
            'addForDomain'  => [
                static fn (EdgeRules $r): mixed => $r->addForDomain('my-site', 'shop.example.com', 'managed.redirect', 'r', $bad),
            ],
            'validate'      => [
                static fn (EdgeRules $r): mixed => $r->validate('my-site', 'managed.redirect', $bad),
            ],
            'update'        => [
                static fn (EdgeRules $r): mixed => $r->update('my-site', 18391, $bad),
            ],
            'bulk'          => [
                static fn (EdgeRules $r): mixed => $r->bulk('my-site', [['op' => 'create', 'rule_key' => 'managed.redirect', 'rule_definition' => $bad]]),
            ],
            'bulkForDomain' => [
                static fn (EdgeRules $r): mixed => $r->bulkForDomain('my-site', 'shop.example.com', [['op' => 'create', 'rule_key' => 'managed.redirect', 'rule_definition' => $bad]]),
            ],
        ];
    }

    /**
     * @param Closure(EdgeRules): mixed $call
     */
    #[DataProvider('invalidJsonProvider')]
    public function testJsonMethodsThrowBeforeSending(Closure $call): void
    {
        $rules = new EdgeRules($this->client());

        try {
            $call($rules);
            self::fail('Expected a JsonException for invalid UTF-8 in the encoded field.');
        } catch (JsonException) {
            // Expected.
        }

        self::assertNull($this->captured, 'No request should be sent when the field cannot be encoded.');
    }

    public function testCatalog(): void
    {
        (new EdgeRules($this->client()))->catalog();

        $this->assertGet('edge-rule-catalog');
    }

    public function testCatalogWithScope(): void
    {
        (new EdgeRules($this->client()))->catalog('site');

        $this->assertGet('edge-rule-catalog?scope=site');
    }

    /**
     * The redirect definition shared by the add, addForDomain, bulk and update
     * cases; it encodes to {@see self::DEF_JSON}.
     *
     * @return array<string, mixed>
     */
    private function definition(): array
    {
        return [
            'version' => 1,
            'input'   => [
                'target_url' => 'https://new.example.com{{http.path}}',
                'conditions' => [
                    ['field' => 'http.host', 'op' => 'eq', 'value' => 'old.example.com'],
                    ['field' => 'http.path', 'op' => 'starts_with', 'value' => '/assets/'],
                ],
            ],
        ];
    }

    /**
     * Decode the captured form-encoded body into its fields.
     *
     * @return array<array-key, mixed>
     */
    private function bodyFields(): array
    {
        self::assertNotNull($this->captured);
        parse_str($this->captured['body'], $fields);

        return $fields;
    }
}
