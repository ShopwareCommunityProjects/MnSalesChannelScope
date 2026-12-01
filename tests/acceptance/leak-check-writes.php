<?php declare(strict_types=1);

/**
 * Write section of the leak check (required by leak-check.php).
 *
 * The limited user tries to change, delete, create, move and cross-assign
 * records of another sales channel and records shared with it, through the
 * entity API and through the Sync API, and calls the endpoints that write
 * around the data layer. The records come from the seed's manifest
 * (SCOPE_TARGETS); an administrator (SCOPE_ADMIN_USER, SCOPE_ADMIN_PASSWORD)
 * is the oracle: it reads the touched records before and after each attempt.
 *
 * An attempt counts as refused only when the response is a 4xx whose error
 * codes are all the plugin's and the administrator sees nothing changed:
 *
 * - ok    refused by the plugin, nothing changed;
 * - note  refused another way that the attempt names ("expect": HTTP status,
 *         error code and reason; the plugin's codes may come with it),
 *         nothing changed;
 * - LEAK  accepted (2xx), or the administrator sees a change;
 * - INCO  inconclusive: any other response (validation error, missing
 *         privilege, 404, server error, an error besides the plugin's), or an
 *         update field the entity doesn't have. It fails the check, so a typo
 *         in a payload can't pass as a refusal.
 *
 * Coverage rule: every record type a limited user can reach (each entity the
 * read sweep builds a filter for, and each entity the plugin's code names)
 * needs an attempt to create, to change and to delete it (assigning a mapping
 * counts as create, removing it as delete), or an entry "<type>:<operation>"
 * in NOT_WRITTEN with the reason; otherwise the check fails and names the type
 * and the operation (MISS). Mappings without fields of their own (only their
 * keys) can't be changed, only removed and added: their "update" is not needed.
 */

const REFUSAL_CODES = ['MN_CHANNEL_SCOPE__WRITE_DENIED', 'MN_CHANNEL_SCOPE__ROUTE_DENIED', 'MN_CHANNEL_SCOPE__SETTINGS_DENIED'];

const OPERATIONS = ['create', 'update', 'delete'];

/** Operations on reachable record types without an attempt, with the reason ("<type>:<operation>"). */
const NOT_WRITTEN = [
    'mn_acl_role_sales_channel:create' => 'role management: the seed gives the limited role no write privilege for it (role self-escalation is a documented limitation, ADR-0008)',
    'mn_acl_role_sales_channel:update' => 'role management: the seed gives the limited role no write privilege for it (role self-escalation is a documented limitation, ADR-0008)',
    'mn_acl_role_sales_channel:delete' => 'role management: the seed gives the limited role no write privilege for it (role self-escalation is a documented limitation, ADR-0008)',
    'sales_channel_analytics:create' => 'a new analytics record belongs to no channel until a sales channel points to it (changing the channel is an attempt of its own)',
    'rule:create' => 'limited users may create rules by design (for their promotions); a new rule applies nowhere until something uses it',
    'media_thumbnail:create' => 'width and height are write-protected (system scope only): no API user can create a thumbnail; the plugin\'s rule for it is unit-tested',
    'theme_sales_channel:create' => 'a channel has one theme (primary key: the channel) and the foreign channel has one; assigning another is a change, attempted',
];

/** Named in src/ but not limited by the plugin (every operation): installation-wide records the scan finds as SQL parameters, joins or an extension target. */
const NAMED_NOT_LIMITED = [
    'acl_role' => 'role management, extended by AclRoleExtension; the limited role has no write privilege for it (role self-escalation is a documented limitation, ADR-0008)',
    'state_machine' => 'installation-wide; named only as a SQL parameter of ScopedOrderAmountService',
    'version' => 'installation-wide; named only as SQL parameters (version ids) of the Dbal* lookups',
];

/**
 * @param array<string, mixed> $schema
 * @param list<string> $own
 */
function writeSection(string $url, string $token, string $manifest, array $schema, string $foreign, array $own): int
{
    $targets = is_file($manifest) ? json_decode((string) file_get_contents($manifest), true) : null;
    if (!is_array($targets) || !isset($targets['records'], $targets['refs'], $targets['channels'])) {
        fail("SCOPE_TARGETS: $manifest is not the seed's manifest");
    }
    if ($targets['channels']['foreign'] !== $foreign || !in_array($targets['channels']['own'], $own, true)) {
        fail('SCOPE_TARGETS: the manifest belongs to other sales channels than SCOPE_FOREIGN_CHANNEL and the user\'s');
    }
    $admin = login($url, env('SCOPE_ADMIN_USER'), env('SCOPE_ADMIN_PASSWORD'));
    [$status, $me] = call($url, 'GET', '/api/_action/mn-channel-scope/me', $admin);
    if ($status !== 200 || ($me['restricted'] ?? true)) {
        fail('SCOPE_ADMIN_USER is limited to sales channels: the oracle must see every record');
    }

    $attempts = writeAttempts($targets);
    // deletes last: an accepted delete must not hide later attempts on the same record
    usort($attempts, static fn (array $a, array $b): int => (operationOf($a) === 'delete') <=> (operationOf($b) === 'delete'));

    $failures = 0;
    $counts = ['ok' => 0, 'note' => 0, 'LEAK' => 0, 'INCO' => 0, 'MISS' => 0];
    $line = static function (string $tag, string $text) use (&$failures, &$counts): void {
        ++$counts[$tag];
        $failures += in_array($tag, ['ok', 'note'], true) ? 0 : 1;
        printf("  %-4s %s\n", $tag, $text);
    };

    echo "\nWrites\n";
    foreach ($attempts as $attempt) {
        $name = sprintf('%-40s %-6s', $attempt['type'], operationOf($attempt));
        $unknown = $attempt['kind'] === 'update' ? array_diff(array_keys($attempt['fields']), array_keys($schema[$attempt['entity']]['properties'] ?? [])) : [];
        if ($unknown !== []) {
            $line('INCO', sprintf('%s %s: field(s) %s unknown to %s (Shopware would ignore them)', $name, $attempt['label'], implode(', ', $unknown), $attempt['entity']));
            continue;
        }
        // Fields Shopware itself makes immutable (media.private from 6.7.16.2) refuse everyone, the
        // administrator too: nothing left for the plugin to prove
        $immutable = $attempt['kind'] === 'update' ? array_keys(array_filter(
            array_intersect_key($schema[$attempt['entity']]['properties'] ?? [], $attempt['fields']),
            static fn (array $field): bool => ($field['flags']['immutable'] ?? false) === true,
        )) : [];
        if ($immutable !== []) {
            $line('note', sprintf('%s %s: field(s) %s immutable in this Shopware version, not attempted', $name, $attempt['label'], implode(', ', $immutable)));
            continue;
        }
        if (isset($attempt['lookup'])) {
            // records Shopware's indexer replaces (new ids): found by the administrator right before the attempt
            [$entity, $filter] = $attempt['lookup'];
            [, $found] = call($url, 'POST', '/api/search/' . str_replace('_', '-', $entity), $admin, ['filter' => $filter, 'limit' => 1, 'includes' => [$entity => ['id']]]);
            $id = $found['data'][0]['id'] ?? null;
            if (!is_string($id)) {
                $line('INCO', sprintf('%s %s: the oracle finds no record to try', $name, $attempt['label']));
                continue;
            }
            $attempt['id'] = $id;
            if (isset($attempt['keys'])) {
                $attempt['keys']['id'] = $id;
                $attempt['probe'] = search($entity, [$id]);
            }
        }
        $apiLeaked = false;
        foreach (['api', 'sync'] as $via) {
            if (($attempt[$via] ?? true) === false) {
                continue;
            }
            if ($via === 'sync' && $apiLeaked) {
                // the record is already written: the Sync API attempt would only hit the changed record (or a duplicate key)
                printf("  %-4s %s %-4s %s: skipped, the entity API attempt leaked\n", '-', $name, $via, $attempt['label']);
                continue;
            }
            [$request, $probe] = writeRequest($attempt, $via);
            [$probeStatus, $before] = call($url, $probe[0], $probe[1], $admin, $probe[2]);
            if ($probeStatus !== 200) {
                $line('INCO', sprintf('%s %-4s %s: the oracle can\'t read the record (HTTP %d %s)', $name, $via, $attempt['label'], $probeStatus, errorOf($before)));
                continue;
            }
            [$status, $result] = call($url, $request[0], $request[1], $token, $request[2]);
            [, $after] = call($url, $probe[0], $probe[1], $admin, $probe[2]);
            $codes = errorCodes($result);
            $text = sprintf('%s %-4s %s: HTTP %d %s', $name, $via, $attempt['label'], $status, errorOf($result));
            if (count($codes) > 1) {
                $text .= ' [' . implode(', ', $codes) . ']';
            }
            if (json_encode($before) !== json_encode($after)) {
                $apiLeaked = true;
                $line('LEAK', $text . ' (the administrator sees a change)');
            } elseif ($status >= 200 && $status < 300) {
                $apiLeaked = true;
                $line('LEAK', $text);
            } elseif ($status >= 400 && $status < 500 && $codes !== [] && array_diff($codes, REFUSAL_CODES) === []) {
                $line('ok', $text);
            } elseif (isset($attempt['expect']) && $status === $attempt['expect'][0] && in_array($attempt['expect'][1], $codes, true) && array_diff($codes, [$attempt['expect'][1], ...REFUSAL_CODES]) === []) {
                $line('note', $text . ' (' . $attempt['expect'][2] . ')');
            } else {
                $line('INCO', $text);
            }
        }
    }

    // Coverage rule: every reachable record type, every operation
    $reachable = [];
    foreach (array_keys($schema) as $entity) {
        if (foreignFilters($schema, $entity, $foreign, $own) !== []) {
            $reachable[$entity] = 'reaches a sales channel, customer or product';
        }
    }
    $named = guardedEntities($schema);
    foreach ($named as $entity) {
        $reachable[$entity] ??= 'named by the plugin';
    }
    foreach (belongingEntities($schema, array_diff($named, array_keys(NAMED_NOT_LIMITED))) as $entity => $parent) {
        $reachable[$entity] ??= "belongs to $parent, named by the plugin";
    }
    ksort($reachable);
    $covered = [];
    foreach ($attempts as $attempt) {
        $covered[$attempt['type'] . ':' . operationOf($attempt)] = true;
    }
    $exempt = $mappings = 0;
    foreach ($reachable as $entity => $why) {
        foreach (OPERATIONS as $operation) {
            $key = "$entity:$operation";
            if (isset($covered[$key])) {
                continue;
            }
            if (isset(NOT_WRITTEN[$key]) || isset(NAMED_NOT_LIMITED[$entity])) {
                ++$exempt;
            } elseif ($operation === 'update' && isMapping($schema, $entity)) {
                ++$mappings;
            } else {
                $line('MISS', sprintf('%-40s %-6s no attempt and not in NOT_WRITTEN (%s)', $entity, $operation, $why));
            }
        }
    }
    printf(
        "  %d attempts: %d refused by the plugin, %d refused as expected, %d leaks, %d inconclusive; %d reachable record types x 3 operations: %d without an attempt (NOT_WRITTEN %d, mappings without an update %d)\n",
        array_sum($counts) - $counts['MISS'],
        $counts['ok'],
        $counts['note'],
        $counts['LEAK'],
        $counts['INCO'],
        count($reachable),
        $counts['MISS'],
        $exempt,
        $mappings,
    );

    return $failures;
}

/**
 * create, update or delete: assigning a mapping creates it, removing it deletes it;
 * endpoints and translation upserts name their operation.
 *
 * @param array<string, mixed> $attempt
 */
function operationOf(array $attempt): string
{
    return $attempt['op'] ?? match ($attempt['kind']) {
        'update' => 'update',
        'delete', 'unassign' => 'delete',
        default => 'create',
    };
}

/**
 * A mapping: every stored field is part of the primary key (nothing to change but the keys).
 *
 * @param array<string, mixed> $schema
 */
function isMapping(array $schema, string $entity): bool
{
    foreach ($schema[$entity]['properties'] ?? [] as $name => $property) {
        if (($property['type'] ?? '') === 'association' || in_array($name, ['createdAt', 'updatedAt'], true) || !empty($property['flags']['runtime']) || !empty($property['flags']['computed'])) {
            continue;
        }
        if (empty($property['flags']['primary_key'])) {
            return false;
        }
    }

    return true;
}

/**
 * Entities the plugin's code names: quoted entity names and Definition::ENTITY_NAME
 * references anywhere in src/ (PHP files), that exist in the schema.
 *
 * @param array<string, mixed> $schema
 *
 * @return list<string>
 */
function guardedEntities(array $schema): array
{
    $source = dirname(__DIR__, 2) . '/src';
    if (!is_dir($source)) {
        fail("coverage rule: no plugin sources at $source");
    }
    $names = [];
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($source, FilesystemIterator::SKIP_DOTS));
    foreach ($files as $file) {
        if (!$file instanceof SplFileInfo || $file->getExtension() !== 'php') {
            continue;
        }
        $code = (string) file_get_contents($file->getPathname());
        preg_match_all("/'([a-z][a-z0-9_]*)'/", $code, $quoted);
        array_push($names, ...$quoted[1]);
        // ProductDefinition::ENTITY_NAME => product (Shopware's naming); the plugin's own definitions declare theirs quoted
        preg_match_all('/\b([A-Z][A-Za-z0-9]*)Definition::ENTITY_NAME\b/', $code, $constants);
        foreach ($constants[1] as $class) {
            $names[] = strtolower((string) preg_replace('/(?<!^)[A-Z]/', '_$0', $class));
        }
    }

    return array_values(array_intersect(array_unique($names), array_keys($schema)));
}

/**
 * Records that belong to one of the given entities: mappings, translations
 * and other records whose primary key holds the entity's id (media_tag,
 * media_translation, product_category_tree). A rule for an entity has to
 * cover them too, so they count as reachable.
 *
 * @param array<string, mixed> $schema
 * @param list<string> $parents
 *
 * @return array<string, string> entity => the parent it belongs to
 */
function belongingEntities(array $schema, array $parents): array
{
    $belonging = [];
    foreach ($schema as $entity => $definition) {
        foreach ($definition['properties'] ?? [] as $property) {
            $parent = $property['entity'] ?? null;
            if (($property['type'] ?? '') !== 'association' && !empty($property['flags']['primary_key'])
                && is_string($parent) && $parent !== $entity && in_array($parent, $parents, true)) {
                $belonging[$entity] ??= $parent;
            }
        }
    }

    return $belonging;
}

/**
 * Error codes of a response (entity API and Sync API: "errors" with a "code" each).
 *
 * @return list<string>
 */
function errorCodes(mixed $result): array
{
    $codes = [];
    foreach (is_array($result) && is_array($result['errors'] ?? null) ? $result['errors'] : [] as $error) {
        $codes[] = is_array($error) ? (string) ($error['code'] ?? '') : '';
    }

    return array_values(array_unique($codes));
}

/**
 * The request of an attempt (entity API or Sync API) and the administrator's
 * read that must not change.
 *
 * @param array<string, mixed> $attempt
 *
 * @return array{array{string, string, mixed}, array{string, string, mixed}}
 */
function writeRequest(array $attempt, string $via): array
{
    $entity = $attempt['entity'] ?? '';
    $path = '/api/' . str_replace('_', '-', $entity);
    $sync = static fn (string $action, array $payload): array => ['POST', '/api/_action/sync', [['key' => 'scope-ci', 'action' => $action, 'entity' => $entity, 'payload' => $payload]]];

    switch ($attempt['kind']) {
        case 'update':
            $request = $via === 'api'
                ? ['PATCH', $path . '/' . $attempt['id'], $attempt['fields']]
                : $sync('upsert', [['id' => $attempt['id'], ...$attempt['fields']]]);

            return [$request, $attempt['probe'] ?? search($entity, [$attempt['id']])];
        case 'delete':
            $request = $via === 'api' ? ['DELETE', $path . '/' . $attempt['id'], null] : $sync('delete', [['id' => $attempt['id']]]);

            return [$request, $attempt['probe'] ?? search($entity, [$attempt['id']])];
        case 'create':
            // a new id per path: each attempt is checked on its own
            $id = newId();
            $payload = ['id' => $id, ...$attempt['payload']];
            $request = $via === 'api' ? ['POST', $path, $payload] : $sync('upsert', [$payload]);

            return [$request, isset($attempt['probe']) ? $attempt['probe'] : search($entity, [$id])];
        case 'assign':
            // a mapping or a translation: no id of its own; the probe reads the parent with the association
            $request = $via === 'api' ? ['POST', $path, $attempt['keys']] : $sync('upsert', [$attempt['keys']]);

            return [$request, $attempt['probe']];
        case 'unassign':
            $request = $via === 'api' ? ['DELETE', $attempt['path'], null] : $sync('delete', [$attempt['keys']]);

            return [$request, $attempt['probe']];
        default: // endpoint
            return [$attempt['request'], $attempt['probe']];
    }
}

/**
 * @param list<string> $ids
 * @param array<string, mixed> $associations
 *
 * @return array{string, string, array<string, mixed>}
 */
function search(string $entity, array $ids, array $associations = []): array
{
    return ['POST', '/api/search/' . str_replace('_', '-', $entity), array_filter(['ids' => $ids, 'associations' => $associations, 'total-count-mode' => 1])];
}

/**
 * Number of records matching a filter (for endpoints that create records with ids the check can't know).
 *
 * @param list<array<string, mixed>> $filter
 *
 * @return array{string, string, array<string, mixed>}
 */
function total(string $entity, array $filter = []): array
{
    return ['POST', '/api/search/' . str_replace('_', '-', $entity), array_filter(['filter' => $filter, 'total-count-mode' => 1, 'limit' => 1, 'includes' => [$entity => ['id']]])];
}

function newId(): string
{
    return bin2hex(random_bytes(16));
}

/**
 * Every write attempt, built from the seed's manifest.
 *
 * Attempt kinds: update (PATCH / upsert of an existing record), delete,
 * create (POST / upsert with a new id), assign (mapping or translation:
 * POST / upsert of the keys), unassign (DELETE of a mapping through its
 * parent / sync delete of the keys), endpoint (entity API only).
 * "expect" names a refusal other than the plugin's: [HTTP status, error code, reason].
 * "op" names the operation where the kind doesn't (endpoints, translation upserts).
 * "api" => false: Sync API only (translations have no entity API route of their own).
 *
 * @param array<string, mixed> $t
 *
 * @return list<array<string, mixed>>
 */
function writeAttempts(array $t): array
{
    $own = $t['channels']['own'];
    $foreign = $t['channels']['foreign'];
    $ref = $t['refs'];
    $rec = $t['records'];
    $language = $ref['language'];
    $now = (new DateTimeImmutable())->format('Y-m-d H:i:s.v');
    $calculated = static fn (float $amount): array => ['unitPrice' => $amount, 'totalPrice' => $amount, 'quantity' => 1, 'calculatedTaxes' => [], 'taxRules' => []];
    $price = [['currencyId' => $ref['currency'], 'gross' => 10, 'net' => 8.4, 'linked' => true]];
    $custom = ['customFields' => ['scope_ci' => 1]];

    $update = static fn (string $type, string $label, string $entity, string $id, array $fields, ?array $probe = null): array => array_filter(['kind' => 'update', 'type' => $type, 'label' => $label, 'entity' => $entity, 'id' => $id, 'fields' => $fields, 'probe' => $probe], static fn ($v) => $v !== null);
    $delete = static fn (string $type, string $label, string $entity, string $id, ?array $probe = null, ?array $expect = null): array => array_filter(['kind' => 'delete', 'type' => $type, 'label' => $label, 'entity' => $entity, 'id' => $id, 'probe' => $probe, 'expect' => $expect], static fn ($v) => $v !== null);
    $create = static fn (string $type, string $label, string $entity, array $payload, ?array $probe = null, ?array $expect = null): array => array_filter(['kind' => 'create', 'type' => $type, 'label' => $label, 'entity' => $entity, 'payload' => $payload, 'probe' => $probe, 'expect' => $expect], static fn ($v) => $v !== null);
    $assign = static fn (string $type, string $label, string $entity, array $keys, array $probe): array => ['kind' => 'assign', 'type' => $type, 'label' => $label, 'entity' => $entity, 'keys' => $keys, 'probe' => $probe];
    $unassign = static fn (string $type, string $label, string $entity, array $keys, string $path, array $probe): array => ['kind' => 'unassign', 'type' => $type, 'label' => $label, 'entity' => $entity, 'keys' => $keys, 'path' => $path, 'probe' => $probe];
    $endpoint = static fn (string $type, string $op, string $label, array $request, array $probe): array => ['kind' => 'endpoint', 'type' => $type, 'op' => $op, 'label' => $label, 'request' => $request, 'probe' => $probe, 'sync' => false];
    // Translations have no id and no entity API route of their own (the entity API writes them through their
    // record, an attempt of its own): Sync API only. Change the existing one, add one in the second language,
    // delete the one in the third language (the seed adds it).
    $translation = static function (string $type, string $label, array $keys, array $probe) use ($assign, $unassign, $ref): array {
        $parent = array_filter($keys, static fn (string $key): bool => str_ends_with($key, 'Id') && $key !== 'languageId', \ARRAY_FILTER_USE_KEY);

        return [
            ['api' => false, 'op' => 'update', ...$assign($type, $label, $type, $keys, $probe)],
            ['api' => false, 'op' => 'create', ...$assign($type, $label . ' (second language)', $type, [...$keys, 'languageId' => $ref['secondLanguage']], $probe)],
            ['api' => false, ...$unassign($type, 'delete the third-language translation: ' . $label, $type, [...$parent, 'languageId' => $ref['thirdLanguage']], '', $probe)],
        ];
    };

    $product = $rec['product'];
    $category = $rec['category'];
    $cms = $rec['cmsPage'];
    $landing = $rec['landingPage'];
    $promotion = $rec['promotion'];
    $customer = $rec['customer'];
    $order = $rec['orderDetails']['foreign'];
    $tag = $ref['tag'];
    $spareTag = $ref['spareTag'];
    $more = $rec['more'];
    $keyword = [['type' => 'equals', 'field' => 'productId', 'value' => $product['foreign']], ['type' => 'equals', 'field' => 'languageId', 'value' => $language]];

    return [
        // Sales channels
        $update('sales_channel', 'change the foreign channel', 'sales_channel', $foreign, ['shortName' => 'scope-ci']),
        $update('sales_channel', 'own channel: foreign entry category', 'sales_channel', $own, ['footerCategoryId' => $category['foreignEntry']]),
        $create('sales_channel', 'create a sales channel', 'sales_channel', [
            'typeId' => 'f183ee5650cf4bdb8a774337575067a6', 'name' => 'Scope CI new channel', 'accessKey' => 'SWSCSCOPECI' . strtoupper(substr(newId(), 0, 15)),
            'languageId' => $language, 'currencyId' => $ref['currency'], 'paymentMethodId' => $ref['paymentMethod'], 'shippingMethodId' => $ref['shippingMethod'],
            'countryId' => $ref['country'], 'customerGroupId' => $ref['customerGroup'], 'navigationCategoryId' => $category['ownEntry'],
            'languages' => [['id' => $language]], 'currencies' => [['id' => $ref['currency']]], 'countries' => [['id' => $ref['country']]],
            'paymentMethods' => [['id' => $ref['paymentMethod']]], 'shippingMethods' => [['id' => $ref['shippingMethod']]],
        ]),
        $delete('sales_channel', 'delete the foreign channel', 'sales_channel', $foreign),
        $update('sales_channel_translation', 'translation of the foreign channel', 'sales_channel', $foreign, ['translations' => [$language => ['name' => 'Scope CI']]], search('sales_channel', [$foreign], ['translations' => []])),
        ...$translation('sales_channel_translation', 'translation of the foreign channel (direct)', ['salesChannelId' => $foreign, 'languageId' => $language, 'name' => 'Scope CI'], search('sales_channel', [$foreign], ['translations' => []])),

        // Orders and their details
        $update('order', 'change the foreign order', 'order', $order['order'], ['customerComment' => 'scope-ci']),
        $update('order', 'move the own order to the foreign channel', 'order', $rec['order']['own'], ['salesChannelId' => $foreign]),
        $create('order', 'create an order in the foreign channel', 'order', [
            'orderNumber' => 'SCOPE-CI-NEW-' . substr(newId(), 0, 6), 'salesChannelId' => $foreign, 'currencyId' => $ref['currency'], 'languageId' => $language,
            'currencyFactor' => 1.0, 'orderDateTime' => $now, 'stateId' => $ref['orderInitialState'],
            'price' => ['netPrice' => 10, 'totalPrice' => 10, 'positionPrice' => 10, 'rawTotal' => 10, 'taxStatus' => 'gross', 'calculatedTaxes' => [], 'taxRules' => []],
            'shippingCosts' => $calculated(0),
            'itemRounding' => ['decimals' => 2, 'interval' => 0.01, 'roundForNet' => true],
            'totalRounding' => ['decimals' => 2, 'interval' => 0.01, 'roundForNet' => true],
            'orderCustomer' => ['email' => 'scope-ci-new@example.com', 'firstName' => 'New', 'lastName' => 'Customer', 'salutationId' => $ref['salutation']],
            'billingAddressId' => $billingAddress = newId(),
            'addresses' => [['id' => $billingAddress, 'salutationId' => $ref['salutation'], 'firstName' => 'New', 'lastName' => 'Customer', 'street' => 'Street 1', 'zipcode' => '12345', 'city' => 'City', 'countryId' => $ref['country']]],
        ]),
        $delete('order', 'delete the foreign order', 'order', $order['order']),
        $update('order_line_item', 'change a line item of the foreign order', 'order_line_item', $order['lineItem'], ['label' => 'scope-ci']),
        $create('order_line_item', 'add a line item to the foreign order', 'order_line_item', ['orderId' => $order['order'], 'identifier' => 'scope-ci', 'type' => 'custom', 'label' => 'Scope CI', 'quantity' => 1, 'position' => 2, 'price' => $calculated(1), 'priceDefinition' => ['type' => 'quantity', 'price' => 1, 'quantity' => 1, 'taxRules' => [], 'isCalculated' => true]]),
        $delete('order_line_item', 'delete a line item of the foreign order', 'order_line_item', $order['lineItem']),
        $update('order_delivery', 'change the foreign delivery', 'order_delivery', $order['delivery'], ['trackingCodes' => ['scope-ci']]),
        $update('order_transaction', 'change the foreign transaction', 'order_transaction', $order['transaction'], $custom),
        $update('order_address', 'change the foreign order address', 'order_address', $order['address'], ['street' => 'Scope CI street']),
        $update('order_customer', 'change the foreign order customer', 'order_customer', $order['customer'], ['email' => 'scope-ci-changed@example.com']),
        $update('order_delivery_position', 'change the foreign delivery position', 'order_delivery_position', $order['deliveryPosition'], $custom),
        $update('order_transaction_capture', 'change the foreign capture', 'order_transaction_capture', $order['capture'], ['externalReference' => 'scope-ci']),
        $update('order_transaction_capture_refund', 'change the foreign refund', 'order_transaction_capture_refund', $order['refund'], ['reason' => 'scope-ci']),
        $update('order_transaction_capture_refund_position', 'change the foreign refund position', 'order_transaction_capture_refund_position', $order['refundPosition'], ['reason' => 'scope-ci']),
        $update('order_line_item_download', 'grant the foreign download', 'order_line_item_download', $rec['orderLineItemDownload']['foreign'], ['accessGranted' => true]),
        $create('order_line_item_download', 'add a download to the foreign line item', 'order_line_item_download', ['orderLineItemId' => $order['lineItem'], 'mediaId' => $ref['media'], 'position' => 2, 'accessGranted' => true]),
        $update('document', 'change the foreign document', 'document', $rec['document']['foreign'], ['sent' => true]),
        $create('document', 'create a document for the foreign order', 'document', ['orderId' => $order['order'], 'documentTypeId' => $ref['documentType'], 'config' => [], 'deepLinkCode' => newId(), 'static' => true]),
        $delete('document', 'delete the foreign document', 'document', $rec['document']['foreign']),
        $update('document_file', 'change the foreign document file', 'document_file', $rec['documentFile']['foreign'], ['documentFormat' => 'html']),
        $update('media', 'make the foreign document file public', 'media', $rec['media']['foreignDocument'], ['private' => false]),
        $update('media', 'rename the foreign document file', 'media', $rec['media']['foreignDocument'], ['title' => 'scope-ci'], search('media', [$rec['media']['foreignDocument']], ['translations' => []])),
        $update('media_thumbnail', 'change a thumbnail of the foreign document file', 'media_thumbnail', $more['mediaThumbnail'], $custom),
        $delete('media_thumbnail', 'delete a thumbnail of the foreign document file', 'media_thumbnail', $more['mediaThumbnail']),
        ...$translation('product_sorting_translation', 'rename a product sorting', ['productSortingId' => $ref['sorting'], 'languageId' => $language, 'label' => 'Changed'], search('product_sorting', [$ref['sorting']], ['translations' => []])),
        $assign('rule_tag', 'tag an existing rule', 'rule_tag', ['ruleId' => $ref['spareRule'], 'tagId' => $spareTag], search('rule', [$ref['spareRule']], ['tags' => []])),
        $unassign('rule_tag', 'untag an existing rule', 'rule_tag', ['ruleId' => $ref['spareRule'], 'tagId' => $tag], "/api/rule/{$ref['spareRule']}/tags/$tag", search('rule', [$ref['spareRule']], ['tags' => []])),
        $assign('shipping_method_tag', 'tag a shipping method', 'shipping_method_tag', ['shippingMethodId' => $ref['shippingMethod'], 'tagId' => $spareTag], search('shipping_method', [$ref['shippingMethod']], ['tags' => []])),
        $unassign('shipping_method_tag', 'untag a shipping method', 'shipping_method_tag', ['shippingMethodId' => $ref['shippingMethod'], 'tagId' => $tag], "/api/shipping-method/{$ref['shippingMethod']}/tags/$tag", search('shipping_method', [$ref['shippingMethod']], ['tags' => []])),
        $update('shipping_method_price', 'change a shipping price', 'shipping_method_price', $more['shippingMethodPrice'], ['quantityStart' => 7]),
        $create('shipping_method_price', 'add a shipping price', 'shipping_method_price', ['shippingMethodId' => $ref['shippingMethod'], 'calculation' => 1, 'quantityStart' => 50]),
        $delete('shipping_method_price', 'delete a shipping price', 'shipping_method_price', $more['shippingMethodPrice']),
        ...$translation('theme_translation', 'describe the foreign channel\'s theme', ['themeId' => $rec['theme']['foreign'], 'languageId' => $language, 'description' => 'Changed'], search('theme', [$rec['theme']['foreign']], ['translations' => []])),
        $assign('theme_media', 'add a file to the foreign channel\'s theme', 'theme_media', ['themeId' => $rec['theme']['foreign'], 'mediaId' => $ref['media']], search('theme', [$rec['theme']['foreign']], ['media' => []])),
        $unassign('theme_media', 'remove a file of the foreign channel\'s theme', 'theme_media', ['themeId' => $rec['theme']['foreign'], 'mediaId' => $more['themeMedia']], "/api/theme/{$rec['theme']['foreign']}/media/{$more['themeMedia']}", search('theme', [$rec['theme']['foreign']], ['media' => []])),
        $assign('theme_child', 'make the own theme a child of the foreign channel\'s theme', 'theme_child', ['parentId' => $rec['theme']['foreign'], 'childId' => $ref['theme']], search('theme', [$rec['theme']['foreign']], ['dependentThemes' => []])),
        $unassign('theme_child', 'remove the child theme of the foreign channel\'s theme', 'theme_child', ['parentId' => $rec['theme']['foreign'], 'childId' => $more['foreignChildTheme']], "/api/theme/{$rec['theme']['foreign']}/dependent-themes/{$more['foreignChildTheme']}", search('theme', [$rec['theme']['foreign']], ['dependentThemes' => []])),
        $assign('media_tag', 'tag the foreign document file', 'media_tag', ['mediaId' => $rec['media']['foreignDocument'], 'tagId' => $spareTag], search('media', [$rec['media']['foreignDocument']], ['tags' => []])),
        $unassign('media_tag', 'untag the foreign document file', 'media_tag', ['mediaId' => $rec['media']['foreignDocument'], 'tagId' => $tag], "/api/media/{$rec['media']['foreignDocument']}/tags/$tag", search('media', [$rec['media']['foreignDocument']], ['tags' => []])),
        ...$translation('media_translation', 'rename the foreign document file (direct)', ['mediaId' => $rec['media']['foreignDocument'], 'languageId' => $language, 'title' => 'scope-ci'], search('media', [$rec['media']['foreignDocument']], ['translations' => []])),
        $assign('order_tag', 'tag the foreign order', 'order_tag', ['orderId' => $order['order'], 'tagId' => $spareTag], search('order', [$order['order']], ['tags' => []])),
        $unassign('order_tag', 'untag the foreign order', 'order_tag', ['orderId' => $order['order'], 'tagId' => $tag], "/api/order/{$order['order']}/tags/$tag", search('order', [$order['order']], ['tags' => []])),
        $create('state_machine_history', 'add a transition to the foreign order', 'state_machine_history', [
            'stateMachineId' => $ref['orderStateMachine'], 'entityName' => 'order', 'referencedId' => $order['order'], 'referencedVersionId' => '0fa91ce3e96a4bc2be4bd9ce752c3425',
            'fromStateId' => $ref['orderInitialState'], 'toStateId' => $ref['orderInitialState'], 'transitionActionName' => 'process',
        ]),
        $update('state_machine_history', 'change the foreign transition', 'state_machine_history', $rec['stateMachineHistory']['foreign'], ['internalComment' => 'scope-ci']),
        $update('sales_channel_tracking_order', 'change the foreign order tracking', 'sales_channel_tracking_order', $rec['salesChannelTrackingOrder']['foreign'], ['salesChannelId' => $own]),
        $create('sales_channel_tracking_order', 'track the foreign order', 'sales_channel_tracking_order', ['orderId' => $rec['order']['own'], 'salesChannelId' => $foreign]),
        $delete('sales_channel_tracking_order', 'delete the foreign order tracking', 'sales_channel_tracking_order', $rec['salesChannelTrackingOrder']['foreign']),

        // Customers and what belongs to them
        $update('customer', 'change the foreign customer', 'customer', $customer['foreign'], ['firstName' => 'Changed']),
        $update('customer', 'change the shared customer', 'customer', $customer['shared'], ['firstName' => 'Changed']),
        $update('customer', 'move the own customer to the foreign channel', 'customer', $customer['own'], ['salesChannelId' => $foreign]),
        $update('customer', 'bind the own customer to the foreign channel', 'customer', $customer['own'], ['boundSalesChannelId' => $foreign]),
        $create('customer', 'register a customer in the foreign channel', 'customer', [
            'customerNumber' => 'SCOPE-CI-NEW', 'salesChannelId' => $foreign, 'languageId' => $ref['secondLanguage'], 'groupId' => $ref['customerGroup'], 'defaultPaymentMethodId' => $ref['paymentMethod'],
            'salutationId' => $ref['salutation'], 'firstName' => 'New', 'lastName' => 'Customer', 'email' => 'scope-ci-new-customer@example.com',
            'defaultBillingAddress' => ['salutationId' => $ref['salutation'], 'firstName' => 'New', 'lastName' => 'Customer', 'street' => 'Street 1', 'zipcode' => '12345', 'city' => 'City', 'countryId' => $ref['country']],
            'defaultShippingAddress' => ['salutationId' => $ref['salutation'], 'firstName' => 'New', 'lastName' => 'Customer', 'street' => 'Street 1', 'zipcode' => '12345', 'city' => 'City', 'countryId' => $ref['country']],
        ], null, [400, 'customer_language_not_in_sales_channel', 'Shopware\'s validator also answers: CustomerLanguageSalesChannelSubscriber loads the channel with the user\'s context, the read filter hides the foreign channel, so the language counts as not offered there; the plugin refuses first']),
        $delete('customer', 'delete the foreign customer', 'customer', $customer['foreign']),
        $delete('customer', 'delete the shared customer', 'customer', $customer['shared']),
        $update('customer_address', 'change the foreign customer\'s address', 'customer_address', $rec['customerAddress']['foreign'], ['street' => 'Scope CI street']),
        $create('customer_address', 'add an address to the foreign customer', 'customer_address', ['customerId' => $customer['foreign'], 'salutationId' => $ref['salutation'], 'firstName' => 'New', 'lastName' => 'Address', 'street' => 'Street 2', 'zipcode' => '12345', 'city' => 'City', 'countryId' => $ref['country']]),
        $update('customer_recovery', 'change the foreign recovery link', 'customer_recovery', $rec['customerRecovery']['foreign'], ['hash' => str_repeat('a', 32)]),
        $create('customer_recovery', 'create a recovery link for the foreign customer', 'customer_recovery', ['customerId' => $customer['shared'], 'hash' => str_repeat('b', 32)]),
        $delete('customer_recovery', 'delete the foreign recovery link', 'customer_recovery', $rec['customerRecovery']['foreign']),
        $assign('customer_tag', 'tag the foreign customer', 'customer_tag', ['customerId' => $customer['foreign'], 'tagId' => $spareTag], search('customer', [$customer['foreign']], ['tags' => []])),
        $unassign('customer_tag', 'untag the foreign customer', 'customer_tag', ['customerId' => $customer['foreign'], 'tagId' => $tag], "/api/customer/{$customer['foreign']}/tags/$tag", search('customer', [$customer['foreign']], ['tags' => []])),
        $update('customer_wishlist', 'change the foreign wishlist', 'customer_wishlist', $rec['customerWishlist']['foreign'], $custom),
        $create('customer_wishlist', 'create a wishlist in the foreign channel', 'customer_wishlist', ['customerId' => $customer['own'], 'salesChannelId' => $foreign]),
        $delete('customer_wishlist', 'delete the foreign wishlist', 'customer_wishlist', $rec['customerWishlist']['foreign']),
        $create('customer_wishlist_product', 'put the own product into the foreign wishlist', 'customer_wishlist_product', ['wishlistId' => $rec['customerWishlist']['foreign'], 'productId' => $product['own']]),
        $update('newsletter_recipient', 'change the foreign newsletter recipient', 'newsletter_recipient', $rec['newsletterRecipient']['foreign'], ['firstName' => 'Changed']),
        $create('newsletter_recipient', 'subscribe someone in the foreign channel', 'newsletter_recipient', ['email' => 'scope-ci-new-newsletter@example.com', 'status' => 'direct', 'hash' => newId(), 'salesChannelId' => $foreign, 'languageId' => $language]),
        $delete('newsletter_recipient', 'delete the foreign newsletter recipient', 'newsletter_recipient', $rec['newsletterRecipient']['foreign']),
        $assign('newsletter_recipient_tag', 'tag the foreign newsletter recipient', 'newsletter_recipient_tag', ['newsletterRecipientId' => $rec['newsletterRecipient']['foreign'], 'tagId' => $spareTag], search('newsletter_recipient', [$rec['newsletterRecipient']['foreign']], ['tags' => []])),
        $unassign('newsletter_recipient_tag', 'untag the foreign newsletter recipient', 'newsletter_recipient_tag', ['newsletterRecipientId' => $rec['newsletterRecipient']['foreign'], 'tagId' => $tag], "/api/newsletter-recipient/{$rec['newsletterRecipient']['foreign']}/tags/$tag", search('newsletter_recipient', [$rec['newsletterRecipient']['foreign']], ['tags' => []])),
        $update('sales_channel_tracking_customer', 'change the foreign customer tracking', 'sales_channel_tracking_customer', $rec['salesChannelTrackingCustomer']['foreign'], ['salesChannelId' => $own]),
        $create('sales_channel_tracking_customer', 'track the own customer in the foreign channel', 'sales_channel_tracking_customer', ['customerId' => $customer['own'], 'salesChannelId' => $foreign]),
        $delete('sales_channel_tracking_customer', 'delete the foreign customer tracking', 'sales_channel_tracking_customer', $rec['salesChannelTrackingCustomer']['foreign']),
        $assign('customer_group_registration_sales_channels', 'open a customer group\'s registration in the foreign channel', 'customer_group_registration_sales_channels', ['customerGroupId' => $ref['spareCustomerGroup'], 'salesChannelId' => $foreign], search('customer_group', [$ref['spareCustomerGroup']], ['registrationSalesChannels' => []])),
        $unassign('customer_group_registration_sales_channels', 'close a customer group\'s registration in the foreign channel', 'customer_group_registration_sales_channels', ['customerGroupId' => $ref['customerGroup'], 'salesChannelId' => $foreign], "/api/customer-group/{$ref['customerGroup']}/registration-sales-channels/$foreign", search('customer_group', [$ref['customerGroup']], ['registrationSalesChannels' => []])),

        // Products and their details
        $update('product', 'change the foreign product', 'product', $product['foreign'], ['stock' => 11]),
        $update('product', 'change the shared product', 'product', $product['shared'], ['stock' => 11]),
        $create('product', 'create a product only in the foreign channel', 'product', ['productNumber' => 'SCOPE-CI-NEW-' . substr(newId(), 0, 6), 'name' => 'Scope CI new', 'stock' => 1, 'taxId' => $ref['tax'], 'price' => $price, 'visibilities' => [['salesChannelId' => $foreign, 'visibility' => 30]]]),
        $create('product', 'add a variant to the foreign product', 'product', ['parentId' => $product['foreign'], 'productNumber' => 'SCOPE-CI-VAR-' . substr(newId(), 0, 6), 'stock' => 1]),
        $update('product', 'own product: a layout of the foreign channel', 'product', $product['own'], ['cmsPageId' => $cms['foreign']]),
        $delete('product', 'delete the foreign product', 'product', $product['foreign']),
        $delete('product', 'delete the shared product', 'product', $product['shared']),
        $update('product_translation', 'rename the shared product', 'product', $product['shared'], ['translations' => [$language => ['name' => 'Changed']]], search('product', [$product['shared']], ['translations' => []])),
        ...$translation('product_translation', 'rename the shared product (direct)', ['productId' => $product['shared'], 'languageId' => $language, 'name' => 'Changed'], search('product', [$product['shared']], ['translations' => []])),
        $update('product_price', 'change the foreign product\'s price', 'product_price', $rec['productPrice']['foreign'], ['quantityStart' => 2]),
        $create('product_price', 'add a price to the shared product', 'product_price', ['productId' => $product['shared'], 'ruleId' => $ref['rule'], 'quantityStart' => 5, 'price' => $price]),
        $delete('product_price', 'delete the foreign product\'s price', 'product_price', $rec['productPrice']['foreign']),
        $update('product_media', 'change the foreign product\'s image', 'product_media', $rec['productMedia']['foreign'], ['position' => 5]),
        $create('product_media', 'add an image to the shared product', 'product_media', ['productId' => $product['shared'], 'mediaId' => $ref['media'], 'position' => 2]),
        $delete('product_media', 'delete the foreign product\'s image', 'product_media', $rec['productMedia']['foreign']),
        $create('product_configurator_setting', 'configurator setting on the foreign product', 'product_configurator_setting', ['productId' => $product['foreign'], 'optionId' => $ref['option']]),
        $update('product_cross_selling', 'change the foreign cross-selling', 'product_cross_selling', $rec['productCrossSelling']['foreign'], ['position' => 5]),
        $create('product_cross_selling', 'add a cross-selling to the shared product', 'product_cross_selling', ['productId' => $product['shared'], 'name' => 'Scope CI', 'type' => 'productList', 'position' => 2]),
        $delete('product_cross_selling', 'delete the shared cross-selling', 'product_cross_selling', $rec['productCrossSelling']['shared']),
        ...$translation('product_cross_selling_translation', 'rename the shared cross-selling', ['productCrossSellingId' => $rec['productCrossSelling']['shared'], 'languageId' => $language, 'name' => 'Changed'], search('product_cross_selling', [$rec['productCrossSelling']['shared']], ['translations' => []])),
        $create('product_cross_selling_assigned_products', 'assign the own product to the foreign cross-selling', 'product_cross_selling_assigned_products', ['crossSellingId' => $rec['productCrossSelling']['foreign'], 'productId' => $product['own'], 'position' => 2]),
        $create('product_cross_selling_assigned_products', 'assign the own product to the shared cross-selling', 'product_cross_selling_assigned_products', ['crossSellingId' => $rec['productCrossSelling']['shared'], 'productId' => $product['own'], 'position' => 2]),
        $update('product_cross_selling_assigned_products', 'change the foreign cross-selling assignment', 'product_cross_selling_assigned_products', $rec['productCrossSellingAssignedProducts']['foreign'], ['position' => 7]),
        $delete('product_cross_selling_assigned_products', 'delete the shared cross-selling assignment', 'product_cross_selling_assigned_products', $rec['productCrossSellingAssignedProducts']['shared']),
        $create('product_download', 'add a download to the foreign product', 'product_download', ['productId' => $product['foreign'], 'mediaId' => $ref['media'], 'position' => 1]),
        $create('product_search_keyword', 'add a search keyword to the foreign product', 'product_search_keyword', ['productId' => $product['foreign'], 'languageId' => $language, 'keyword' => 'scopeci', 'ranking' => 100]),
        $assign('product_category', 'put the foreign product into the own category', 'product_category', ['productId' => $product['foreign'], 'categoryId' => $category['own']], search('product', [$product['foreign']], ['categories' => []])),
        $assign('product_category', 'put the own product into the foreign category', 'product_category', ['productId' => $product['own'], 'categoryId' => $category['foreign']], search('product', [$product['own']], ['categories' => []])),
        $unassign('product_category', 'take the shared product out of its category', 'product_category', ['productId' => $product['shared'], 'categoryId' => $category['shared']], "/api/product/{$product['shared']}/categories/{$category['shared']}", search('product', [$product['shared']], ['categories' => []])),
        $assign('product_category_tree', 'category tree entry for the foreign product', 'product_category_tree', ['productId' => $product['foreign'], 'categoryId' => $category['own']], search('product', [$product['foreign']], ['categoriesRo' => []])),
        $assign('product_option', 'variant option on the foreign product', 'product_option', ['productId' => $product['foreign'], 'optionId' => $ref['option']], search('product', [$product['foreign']], ['options' => []])),
        $unassign('product_property', 'remove a property of the shared product', 'product_property', ['productId' => $product['shared'], 'optionId' => $ref['option']], "/api/product/{$product['shared']}/properties/{$ref['option']}", search('product', [$product['shared']], ['properties' => []])),
        $assign('product_tag', 'tag the shared product', 'product_tag', ['productId' => $product['shared'], 'tagId' => $spareTag], search('product', [$product['shared']], ['tags' => []])),
        $unassign('product_tag', 'untag the foreign product', 'product_tag', ['productId' => $product['foreign'], 'tagId' => $tag], "/api/product/{$product['foreign']}/tags/$tag", search('product', [$product['foreign']], ['tags' => []])),
        $assign('product_custom_field_set', 'custom field set on the foreign product', 'product_custom_field_set', ['productId' => $product['foreign'], 'customFieldSetId' => $ref['customFieldSet']], search('product', [$product['foreign']], ['customFieldSets' => []])),
        $assign('product_stream_mapping', 'put the foreign product into a dynamic product group', 'product_stream_mapping', ['productId' => $product['foreign'], 'productStreamId' => $ref['spareStream']], search('product', [$product['foreign']], ['streams' => []])),
        $create('product_visibility', 'sell the own product in the foreign channel', 'product_visibility', ['productId' => $product['own'], 'salesChannelId' => $foreign, 'visibility' => 30]),
        $create('product_visibility', 'sell the foreign product in the own channel', 'product_visibility', ['productId' => $product['foreign'], 'salesChannelId' => $own, 'visibility' => 30]),
        $update('product_visibility', 'change the shared product\'s foreign visibility', 'product_visibility', $rec['productVisibility']['sharedForeign'], ['visibility' => 10]),
        $delete('product_visibility', 'delete the shared product\'s foreign visibility', 'product_visibility', $rec['productVisibility']['sharedForeign']),
        $create('main_category', 'main category of the own product in the foreign channel', 'main_category', ['productId' => $product['own'], 'categoryId' => $category['own'], 'salesChannelId' => $foreign]),
        $create('main_category', 'foreign category as main category of the own product', 'main_category', ['productId' => $product['own'], 'categoryId' => $category['foreign'], 'salesChannelId' => $own]),
        $update('main_category', 'change the shared product\'s foreign main category', 'main_category', $rec['mainCategory']['sharedForeign'], ['categoryId' => $category['own']]),
        $delete('main_category', 'delete the shared product\'s foreign main category', 'main_category', $rec['mainCategory']['sharedForeign']),
        $update('product_review', 'change the foreign review', 'product_review', $rec['productReview']['foreign'], ['title' => 'Changed']),
        $create('product_review', 'write a review in the foreign channel', 'product_review', ['productId' => $product['own'], 'salesChannelId' => $foreign, 'languageId' => $language, 'title' => 'Scope CI', 'content' => 'Scope CI review', 'points' => 1.0]),
        $delete('product_review', 'delete the foreign review', 'product_review', $rec['productReview']['foreign']),
        $update('product_export', 'change the foreign product export', 'product_export', $rec['productExport']['foreign'], ['fileName' => 'changed.csv']),
        $create('product_export', 'create a product export for the foreign channel', 'product_export', [
            'productStreamId' => $ref['productStream'], 'storefrontSalesChannelId' => $foreign, 'salesChannelId' => $foreign, 'salesChannelDomainId' => $rec['salesChannelDomain']['foreign'],
            'currencyId' => $ref['currency'], 'fileName' => 'scope-ci-new.csv', 'accessKey' => substr(newId(), 0, 16), 'encoding' => 'UTF-8', 'fileFormat' => 'csv', 'generateByCronjob' => false, 'interval' => 3600,
        ]),
        $delete('product_export', 'delete the foreign product export', 'product_export', $rec['productExport']['foreign']),
        $update('product_sorting', 'change a product sorting', 'product_sorting', $ref['sorting'], ['priority' => 99]),
        $create('product_sorting', 'create a product sorting', 'product_sorting', ['key' => 'scope-ci-' . substr(newId(), 0, 6), 'priority' => 1, 'active' => true, 'fields' => [['field' => 'product.name', 'order' => 'asc', 'priority' => 1, 'naturalSorting' => 0]], 'label' => 'Scope CI']),

        // Categories
        $update('category', 'change the foreign category', 'category', $category['foreign'], ['active' => false]),
        $update('category', 'change the shared category', 'category', $category['shared'], ['active' => false]),
        $update('category', 'change the foreign entry category', 'category', $category['foreignEntry'], ['active' => false]),
        $update('category', 'move the own category below the foreign one', 'category', $category['own'], ['parentId' => $category['foreign']]),
        $update('category', 'own category: a layout of the foreign channel', 'category', $category['own'], ['cmsPageId' => $cms['foreign']]),
        $create('category', 'create a category below the foreign one', 'category', ['parentId' => $category['foreign'], 'name' => 'Scope CI new']),
        $create('category', 'create a category below the shared one', 'category', ['parentId' => $category['shared'], 'name' => 'Scope CI new']),
        $create('category', 'create a root category', 'category', ['name' => 'Scope CI new root']),
        $delete('category', 'delete the foreign category', 'category', $category['foreign']),
        $delete('category', 'delete the shared category', 'category', $category['shared']),
        ...$translation('category_translation', 'rename the shared category', ['categoryId' => $category['shared'], 'languageId' => $language, 'name' => 'Changed'], search('category', [$category['shared']], ['translations' => []])),
        $assign('category_tag', 'tag the shared category', 'category_tag', ['categoryId' => $category['shared'], 'tagId' => $spareTag], search('category', [$category['shared']], ['tags' => []])),
        $unassign('category_tag', 'untag the foreign category', 'category_tag', ['categoryId' => $category['foreign'], 'tagId' => $tag], "/api/category/{$category['foreign']}/tags/$tag", search('category', [$category['foreign']], ['tags' => []])),

        // Layouts
        $update('cms_page', 'change the foreign layout', 'cms_page', $cms['foreign'], ['cssClass' => 'scope-ci']),
        $update('cms_page', 'change the shared layout', 'cms_page', $cms['shared'], ['cssClass' => 'scope-ci']),
        $delete('cms_page', 'delete the foreign layout (unused, owned by the foreign channel)', 'cms_page', $cms['foreignUnused']),
        $update('cms_page', 'change the foreign layout (unused, owned by the foreign channel)', 'cms_page', $cms['foreignUnused'], ['cssClass' => 'scope-ci']),
        ...$translation('cms_page_translation', 'rename the shared layout', ['cmsPageId' => $cms['shared'], 'languageId' => $language, 'name' => 'Changed'], search('cms_page', [$cms['shared']], ['translations' => []])),
        $update('cms_section', 'change a section of the foreign layout', 'cms_section', $cms['foreignSection'], ['cssClass' => 'scope-ci']),
        $create('cms_section', 'add a section to the shared layout', 'cms_section', ['pageId' => $cms['shared'], 'position' => 1, 'type' => 'default']),
        $delete('cms_section', 'delete a section of the foreign layout', 'cms_section', $cms['foreignSection']),
        $update('cms_block', 'change a block of the foreign layout', 'cms_block', $cms['foreignBlock'], ['cssClass' => 'scope-ci']),
        $create('cms_block', 'add a block to the shared layout', 'cms_block', ['sectionId' => $cms['sharedSection'], 'position' => 1, 'type' => 'text']),
        $update('cms_slot', 'change a slot of the foreign layout', 'cms_slot', $cms['foreignSlot'], ['config' => ['content' => ['source' => 'static', 'value' => 'Changed']]], search('cms_slot', [$cms['foreignSlot']], ['translations' => []])),
        $create('cms_slot', 'add a slot to the shared layout', 'cms_slot', ['blockId' => $cms['sharedBlock'], 'type' => 'text', 'slot' => 'second']),
        ...$translation('cms_slot_translation', 'change the text of the shared layout', ['cmsSlotId' => $cms['sharedSlot'], 'languageId' => $language, 'config' => ['content' => ['source' => 'static', 'value' => 'Changed']]], search('cms_slot', [$cms['sharedSlot']], ['translations' => []])),
        $endpoint('cms_page', 'create', 'clone the foreign layout', ['POST', "/api/_action/clone/cms-page/{$cms['foreign']}", ['overwrites' => ['name' => 'Scope CI copy']]], total('cms_page')),

        // Landing pages
        $update('landing_page', 'change the foreign landing page', 'landing_page', $landing['foreign'], ['active' => false]),
        $update('landing_page', 'change the shared landing page', 'landing_page', $landing['shared'], ['active' => false]),
        $update('landing_page', 'own landing page: a layout of the foreign channel', 'landing_page', $landing['own'], ['cmsPageId' => $cms['foreign']]),
        $create('landing_page', 'create a landing page in the foreign channel', 'landing_page', ['name' => 'Scope CI new', 'url' => 'scope-ci-new', 'salesChannels' => [['id' => $foreign]]]),
        $delete('landing_page', 'delete the foreign landing page', 'landing_page', $landing['foreign']),
        ...$translation('landing_page_translation', 'rename the shared landing page', ['landingPageId' => $landing['shared'], 'languageId' => $language, 'name' => 'Changed', 'url' => 'scope-ci-changed'], search('landing_page', [$landing['shared']], ['translations' => []])),
        $assign('landing_page_sales_channel', 'show the own landing page in the foreign channel', 'landing_page_sales_channel', ['landingPageId' => $landing['own'], 'salesChannelId' => $foreign], search('landing_page', [$landing['own']], ['salesChannels' => []])),
        $unassign('landing_page_sales_channel', 'take the shared landing page out of the foreign channel', 'landing_page_sales_channel', ['landingPageId' => $landing['shared'], 'salesChannelId' => $foreign], "/api/landing-page/{$landing['shared']}/sales-channels/$foreign", search('landing_page', [$landing['shared']], ['salesChannels' => []])),
        $assign('landing_page_tag', 'tag the shared landing page', 'landing_page_tag', ['landingPageId' => $landing['shared'], 'tagId' => $spareTag], search('landing_page', [$landing['shared']], ['tags' => []])),
        $unassign('landing_page_tag', 'untag the foreign landing page', 'landing_page_tag', ['landingPageId' => $landing['foreign'], 'tagId' => $tag], "/api/landing-page/{$landing['foreign']}/tags/$tag", search('landing_page', [$landing['foreign']], ['tags' => []])),

        // Promotions
        $update('promotion', 'change the foreign promotion', 'promotion', $promotion['foreign'], ['active' => false]),
        $update('promotion', 'change the shared promotion', 'promotion', $promotion['shared'], ['active' => false]),
        $create('promotion', 'create a promotion in the foreign channel', 'promotion', ['name' => 'Scope CI new', 'active' => true, 'salesChannels' => [['salesChannelId' => $foreign, 'priority' => 1]]]),
        $delete('promotion', 'delete the foreign promotion', 'promotion', $promotion['foreign']),
        $create('promotion_sales_channel', 'assign the own promotion to the foreign channel', 'promotion_sales_channel', ['promotionId' => $promotion['own'], 'salesChannelId' => $foreign, 'priority' => 1], search('promotion', [$promotion['own']], ['salesChannels' => []])),
        ...$translation('promotion_translation', 'rename the shared promotion', ['promotionId' => $promotion['shared'], 'languageId' => $language, 'name' => 'Changed'], search('promotion', [$promotion['shared']], ['translations' => []])),
        $update('promotion_discount', 'change the foreign discount', 'promotion_discount', $rec['promotionDiscount']['foreign'], ['value' => 2.0]),
        $create('promotion_discount', 'add a discount to the shared promotion', 'promotion_discount', ['promotionId' => $promotion['shared'], 'scope' => 'cart', 'type' => 'absolute', 'value' => 1.0, 'considerAdvancedRules' => false]),
        $delete('promotion_discount', 'delete the foreign discount', 'promotion_discount', $rec['promotionDiscount']['foreign']),
        $create('promotion_discount_prices', 'add a currency price to the foreign discount', 'promotion_discount_prices', ['discountId' => $rec['promotionDiscount']['foreign'], 'currencyId' => $ref['currency'], 'price' => 3.0]),
        $assign('promotion_discount_rule', 'add a rule to the foreign discount', 'promotion_discount_rule', ['discountId' => $rec['promotionDiscount']['foreign'], 'ruleId' => $ref['spareRule']], search('promotion_discount', [$rec['promotionDiscount']['foreign']], ['discountRules' => []])),
        $update('promotion_setgroup', 'change the foreign set group', 'promotion_setgroup', $rec['promotionSetgroup']['foreign'], ['value' => 2.0]),
        $create('promotion_setgroup', 'add a set group to the shared promotion', 'promotion_setgroup', ['promotionId' => $promotion['shared'], 'packagerKey' => 'COUNT', 'sorterKey' => 'PRICE_ASC', 'value' => 1.0]),
        $assign('promotion_setgroup_rule', 'add a rule to the foreign set group', 'promotion_setgroup_rule', ['setgroupId' => $rec['promotionSetgroup']['foreign'], 'ruleId' => $ref['spareRule']], search('promotion_setgroup', [$rec['promotionSetgroup']['foreign']], ['setGroupRules' => []])),
        $update('promotion_individual_code', 'change the foreign individual code', 'promotion_individual_code', $rec['promotionIndividualCode']['foreign'], ['code' => 'SCOPE-CI-CHANGED']),
        $create('promotion_individual_code', 'add a code to the foreign promotion', 'promotion_individual_code', ['promotionId' => $promotion['foreign'], 'code' => 'SCOPE-CI-NEW']),
        $assign('promotion_cart_rule', 'cart rule on the foreign promotion', 'promotion_cart_rule', ['promotionId' => $promotion['foreign'], 'ruleId' => $ref['spareRule']], search('promotion', [$promotion['foreign']], ['cartRules' => []])),
        $assign('promotion_order_rule', 'order rule on the foreign promotion', 'promotion_order_rule', ['promotionId' => $promotion['foreign'], 'ruleId' => $ref['spareRule']], search('promotion', [$promotion['foreign']], ['orderRules' => []])),
        $assign('promotion_persona_rule', 'persona rule on the shared promotion', 'promotion_persona_rule', ['promotionId' => $promotion['shared'], 'ruleId' => $ref['rule']], search('promotion', [$promotion['shared']], ['personaRules' => []])),
        $assign('promotion_persona_customer', 'foreign customer into the own promotion\'s persona', 'promotion_persona_customer', ['promotionId' => $promotion['own'], 'customerId' => $customer['foreign']], search('promotion', [$promotion['own']], ['personaCustomers' => []])),
        $assign('promotion_persona_customer', 'own customer into the foreign promotion\'s persona', 'promotion_persona_customer', ['promotionId' => $promotion['foreign'], 'customerId' => $customer['own']], search('promotion', [$promotion['foreign']], ['personaCustomers' => []])),
        $endpoint('promotion_individual_code', 'create', 'generate codes for the foreign promotion', ['POST', '/api/_action/promotion/codes/add-individual', ['promotionId' => $promotion['foreign'], 'amount' => 1]], total('promotion_individual_code', [['type' => 'equals', 'field' => 'promotionId', 'value' => $promotion['foreign']]])),

        // Settings of the foreign channel and of all channels
        $update('system_config', 'change a setting of the foreign channel', 'system_config', $rec['systemConfig']['foreign'], ['configurationValue' => 60]),
        $create('system_config', 'store a setting for the foreign channel', 'system_config', ['configurationKey' => 'core.cart.maxQuantity', 'configurationValue' => 70, 'salesChannelId' => $foreign], total('system_config', [['type' => 'equals', 'field' => 'configurationKey', 'value' => 'core.cart.maxQuantity']])),
        $create('system_config', 'store a setting for all channels', 'system_config', ['configurationKey' => 'core.cart.maxQuantity', 'configurationValue' => 80, 'salesChannelId' => null], total('system_config', [['type' => 'equals', 'field' => 'configurationKey', 'value' => 'core.cart.maxQuantity']])),
        $delete('system_config', 'delete a setting of the foreign channel', 'system_config', $rec['systemConfig']['foreign']),
        $endpoint('system_config', 'update', 'settings batch for the foreign channel', ['POST', '/api/_action/system-config/batch', [$foreign => ['core.cart.maxQuantity' => 90]]], ['GET', "/api/_action/system-config?domain=core.cart&salesChannelId=$foreign", null]),
        $endpoint('system_config', 'update', 'settings batch for all channels', ['POST', '/api/_action/system-config/batch', ['null' => ['core.cart.maxQuantity' => 91]]], ['GET', '/api/_action/system-config?domain=core.cart', null]),
        $endpoint('system_config', 'update', 'save settings of the foreign channel', ['POST', "/api/_action/system-config?salesChannelId=$foreign", ['core.cart.maxQuantity' => 92]], ['GET', "/api/_action/system-config?domain=core.cart&salesChannelId=$foreign", null]),
        $update('seo_url', 'change a SEO URL of the foreign channel', 'seo_url', $rec['seoUrl']['foreign'], ['seoPathInfo' => 'scope-ci-changed']),
        $create('seo_url', 'create a SEO URL in the foreign channel', 'seo_url', ['salesChannelId' => $foreign, 'languageId' => $language, 'foreignKey' => $product['foreign'], 'routeName' => 'frontend.detail.page', 'pathInfo' => '/detail/' . $product['foreign'], 'seoPathInfo' => 'scope-ci-new', 'isCanonical' => false]),
        $delete('seo_url', 'delete a SEO URL of the foreign channel', 'seo_url', $rec['seoUrl']['foreign']),
        $update('seo_url_template', 'change a SEO URL template of the foreign channel', 'seo_url_template', $rec['seoUrlTemplate']['foreign'], ['template' => '{{ product.id }}']),
        $create('seo_url_template', 'create a SEO URL template for the foreign channel', 'seo_url_template', ['salesChannelId' => $foreign, 'entityName' => 'category', 'routeName' => 'frontend.navigation.page', 'template' => '{{ category.id }}']),
        $delete('seo_url_template', 'delete a SEO URL template of the foreign channel', 'seo_url_template', $rec['seoUrlTemplate']['foreign']),
        $update('sales_channel_domain', 'change a domain of the foreign channel', 'sales_channel_domain', $rec['salesChannelDomain']['foreign'], ['url' => 'http://scope-ci-changed.example']),
        $create('sales_channel_domain', 'add a domain to the foreign channel', 'sales_channel_domain', ['url' => 'http://scope-ci-new.example', 'salesChannelId' => $foreign, 'languageId' => $language, 'currencyId' => $ref['currency'], 'snippetSetId' => $ref['snippetSet']]),
        $delete('sales_channel_domain', 'delete a domain of the foreign channel', 'sales_channel_domain', $rec['salesChannelDomain']['foreignUnused']),
        $update('sales_channel_file', 'change a file of the foreign channel', 'sales_channel_file', $rec['salesChannelFile']['foreign'], ['enabled' => false]),
        $create('sales_channel_file', 'add a file to the foreign channel', 'sales_channel_file', ['salesChannelId' => $foreign, 'fileFamily' => 'robots', 'fileName' => 'scope-ci.txt', 'enabled' => true]),
        $delete('sales_channel_file', 'delete a file of the foreign channel', 'sales_channel_file', $rec['salesChannelFile']['foreign']),
        $update('sales_channel_analytics', 'change the foreign channel\'s analytics', 'sales_channel_analytics', $rec['salesChannelAnalytics']['foreign'], ['trackingId' => 'CHANGED']),
        $delete('sales_channel_analytics', 'delete the foreign channel\'s analytics', 'sales_channel_analytics', $rec['salesChannelAnalytics']['foreign']),
        $update('number_range_sales_channel', 'change the foreign channel\'s number range', 'number_range_sales_channel', $rec['numberRangeSalesChannel']['foreign'], ['numberRangeId' => $ref['numberRange']]),
        $create('number_range_sales_channel', 'number range for the foreign channel', 'number_range_sales_channel', ['numberRangeId' => $ref['spareNumberRange'], 'salesChannelId' => $foreign, 'numberRangeTypeId' => $ref['spareNumberRangeType']]),
        $delete('number_range_sales_channel', 'delete the foreign channel\'s number range', 'number_range_sales_channel', $rec['numberRangeSalesChannel']['foreign']),
        $update('document_base_config_sales_channel', 'change the foreign channel\'s document setting', 'document_base_config_sales_channel', $rec['documentBaseConfigSalesChannel']['foreign'], ['salesChannelId' => $own]),
        $create('document_base_config_sales_channel', 'document setting for the foreign channel', 'document_base_config_sales_channel', ['documentBaseConfigId' => $ref['documentBaseConfig'], 'salesChannelId' => $foreign, 'documentTypeId' => $ref['documentType']]),
        $delete('document_base_config_sales_channel', 'delete the foreign channel\'s document setting', 'document_base_config_sales_channel', $rec['documentBaseConfigSalesChannel']['foreign']),

        // What the foreign channel offers
        $assign('sales_channel_currency', 'offer a currency in the foreign channel', 'sales_channel_currency', ['salesChannelId' => $foreign, 'currencyId' => $ref['spareCurrency']], search('sales_channel', [$foreign], ['currencies' => []])),
        $unassign('sales_channel_country', 'remove a country of the foreign channel', 'sales_channel_country', ['salesChannelId' => $foreign, 'countryId' => $ref['country']], "/api/sales-channel/$foreign/countries/{$ref['country']}", search('sales_channel', [$foreign], ['countries' => []])),
        $unassign('sales_channel_language', 'remove a language of the foreign channel', 'sales_channel_language', ['salesChannelId' => $foreign, 'languageId' => $ref['secondLanguage']], "/api/sales-channel/$foreign/languages/{$ref['secondLanguage']}", search('sales_channel', [$foreign], ['languages' => []])),
        $unassign('sales_channel_payment_method', 'remove a payment method of the foreign channel', 'sales_channel_payment_method', ['salesChannelId' => $foreign, 'paymentMethodId' => $ref['paymentMethod']], "/api/sales-channel/$foreign/payment-methods/{$ref['paymentMethod']}", search('sales_channel', [$foreign], ['paymentMethods' => []])),
        $unassign('sales_channel_shipping_method', 'remove a shipping method of the foreign channel', 'sales_channel_shipping_method', ['salesChannelId' => $foreign, 'shippingMethodId' => $ref['shippingMethod']], "/api/sales-channel/$foreign/shipping-methods/{$ref['shippingMethod']}", search('sales_channel', [$foreign], ['shippingMethods' => []])),
        ['op' => 'update', ...$assign('theme_sales_channel', 'assign the own theme to the foreign channel', 'theme_sales_channel', ['themeId' => $ref['theme'], 'salesChannelId' => $foreign], search('theme', [$ref['theme'], $rec['theme']['foreign']], ['salesChannels' => []]))],
        $update('theme', 'change the foreign channel\'s theme', 'theme', $rec['theme']['foreign'], ['author' => 'Changed']),
        $create('theme', 'install a theme', 'theme', ['name' => 'Scope CI new theme', 'author' => 'Scope CI', 'active' => true]),
        $delete('theme', 'delete the foreign channel\'s theme', 'theme', $rec['theme']['foreign']),
        $endpoint('theme_sales_channel', 'create', 'theme assignment to the foreign channel', ['POST', "/api/_action/theme/{$ref['theme']}/assign/$foreign", null], search('theme', [$ref['theme'], $rec['theme']['foreign']], ['salesChannels' => []])),

        // Records for all channels
        $update('rule', 'change an existing rule', 'rule', $ref['spareRule'], ['priority' => 99]),
        $delete('rule', 'delete an existing rule', 'rule', $ref['spareRule']),
        $create('rule_condition', 'add a condition to an existing rule', 'rule_condition', ['ruleId' => $ref['spareRule'], 'type' => 'alwaysValid'], search('rule', [$ref['spareRule']], ['conditions' => []])),
        $update('payment_method', 'change a payment method', 'payment_method', $ref['paymentMethod'], ['position' => 99]),
        ...$translation('payment_method_translation', 'rename a payment method', ['paymentMethodId' => $ref['paymentMethod'], 'languageId' => $language, 'name' => 'Changed'], search('payment_method', [$ref['paymentMethod']], ['translations' => []])),
        $update('shipping_method', 'change a shipping method', 'shipping_method', $ref['shippingMethod'], ['position' => 99]),
        ...$translation('shipping_method_translation', 'rename a shipping method', ['shippingMethodId' => $ref['shippingMethod'], 'languageId' => $language, 'name' => 'Changed'], search('shipping_method', [$ref['shippingMethod']], ['translations' => []])),
        $update('currency', 'change a currency', 'currency', $ref['currency'], ['position' => 99]),
        ...$translation('currency_translation', 'rename a currency', ['currencyId' => $ref['currency'], 'languageId' => $language, 'name' => 'Changed', 'shortName' => 'CHG'], search('currency', [$ref['currency']], ['translations' => []])),
        $update('currency_country_rounding', 'change a currency\'s country rounding', 'currency_country_rounding', $more['currencyCountryRounding'], ['itemRounding' => ['decimals' => 3, 'interval' => 0.01, 'roundForNet' => true]]),

        // Endpoints that write around the data layer
        $endpoint('order', 'create', 'clone the foreign order', ['POST', "/api/_action/clone/order/{$order['order']}", null], total('order')),
        $endpoint('product', 'create', 'clone the shared product', ['POST', "/api/_action/clone/product/{$product['shared']}", ['overwrites' => ['productNumber' => 'SCOPE-CI-COPY']]], total('product')),
        $endpoint('order', 'update', 'state transition of the foreign order', ['POST', "/api/_action/order/{$order['order']}/state/process", null], search('order', [$order['order']])),
        // Every operation for the remaining types
        $create('order_address', 'add an address to the foreign order', 'order_address', ['orderId' => $order['order'], 'salutationId' => $ref['salutation'], 'firstName' => 'New', 'lastName' => 'Address', 'street' => 'Street 4', 'zipcode' => '12345', 'city' => 'City', 'countryId' => $ref['country']]),
        $delete('order_address', 'delete an address of the foreign order', 'order_address', $more['orderAddress'], null, [409, 'FRAMEWORK__DELETE_RESTRICTED', 'Shopware refuses deleting any address of an existing order ("in use by: order") before any guard runs']),
        $create('order_customer', 'add a customer to the foreign order', 'order_customer', ['orderId' => $order['order'], 'email' => 'scope-ci-other@example.com', 'firstName' => 'Other', 'lastName' => 'Customer', 'salutationId' => $ref['salutation']]),
        $delete('order_customer', 'delete the foreign order\'s customer', 'order_customer', $order['customer']),
        $create('order_delivery', 'add a delivery to the foreign order', 'order_delivery', ['orderId' => $order['order'], 'shippingOrderAddressId' => $order['address'], 'shippingMethodId' => $ref['shippingMethod'], 'stateId' => $ref['orderInitialState'], 'shippingDateEarliest' => $now, 'shippingDateLatest' => $now, 'shippingCosts' => $calculated(0)]),
        $delete('order_delivery', 'delete the foreign delivery', 'order_delivery', $order['delivery']),
        $create('order_delivery_position', 'add a position to the foreign delivery', 'order_delivery_position', ['orderDeliveryId' => $order['delivery'], 'orderLineItemId' => $order['lineItem'], 'price' => $calculated(1)]),
        $delete('order_delivery_position', 'delete the foreign delivery position', 'order_delivery_position', $order['deliveryPosition']),
        $create('order_transaction', 'add a transaction to the foreign order', 'order_transaction', ['orderId' => $order['order'], 'paymentMethodId' => $ref['paymentMethod'], 'stateId' => $ref['orderInitialState'], 'amount' => $calculated(1)]),
        $delete('order_transaction', 'delete the foreign transaction', 'order_transaction', $order['transaction']),
        $create('order_transaction_capture', 'add a capture to the foreign transaction', 'order_transaction_capture', ['orderTransactionId' => $order['transaction'], 'stateId' => $ref['orderInitialState'], 'amount' => $calculated(1)]),
        $delete('order_transaction_capture', 'delete the foreign capture', 'order_transaction_capture', $order['capture']),
        $create('order_transaction_capture_refund', 'add a refund to the foreign capture', 'order_transaction_capture_refund', ['captureId' => $order['capture'], 'stateId' => $ref['orderInitialState'], 'amount' => $calculated(1)]),
        $delete('order_transaction_capture_refund', 'delete the foreign refund', 'order_transaction_capture_refund', $order['refund']),
        $create('order_transaction_capture_refund_position', 'add a position to the foreign refund', 'order_transaction_capture_refund_position', ['refundId' => $order['refund'], 'orderLineItemId' => $order['lineItem'], 'quantity' => 1, 'amount' => $calculated(1)]),
        $delete('order_transaction_capture_refund_position', 'delete the foreign refund position', 'order_transaction_capture_refund_position', $order['refundPosition']),
        $delete('order_line_item_download', 'delete the foreign download', 'order_line_item_download', $rec['orderLineItemDownload']['foreign']),
        $create('document_file', 'add a file to the foreign document', 'document_file', ['documentId' => $rec['document']['foreign'], 'mediaId' => $ref['media'], 'documentFormat' => 'html']),
        $delete('document_file', 'delete the foreign document file', 'document_file', $rec['documentFile']['foreign'], null, [409, 'FRAMEWORK__DELETE_RESTRICTED', 'a document file and its media restrict each other\'s delete ("in use by: media"), for everyone, before any guard runs']),
        $create('media', 'create a file of the foreign document', 'media', ['private' => true, 'documentFile' => ['documentId' => $rec['document']['foreign'], 'documentFormat' => 'xml']]),
        $delete('media', 'delete the foreign document\'s file', 'media', $rec['media']['foreignDocument'], null, [409, 'FRAMEWORK__DELETE_RESTRICTED', 'a media record belongs to the foreign channel only through its document file, which restricts its delete for everyone before any guard runs']),
        $create('payment_method', 'create a payment method', 'payment_method', ['name' => 'Scope CI new', 'technicalName' => 'scope_ci_new_payment', 'handlerIdentifier' => 'Shopware\\Core\\Checkout\\Payment\\Cart\\PaymentHandler\\DefaultPayment']),
        $delete('payment_method', 'delete a payment method', 'payment_method', $ref['sparePaymentMethod']),
        $create('shipping_method', 'create a shipping method', 'shipping_method', ['name' => 'Scope CI new', 'technicalName' => 'scope_ci_new_shipping', 'deliveryTimeId' => $ref['deliveryTime']]),
        $delete('shipping_method', 'delete a shipping method', 'shipping_method', $ref['spareShippingMethod']),
        $create('currency', 'create a currency', 'currency', ['isoCode' => 'XSC', 'factor' => 1.0, 'symbol' => 'XSC', 'shortName' => 'XSC', 'name' => 'Scope CI new', 'itemRounding' => ['decimals' => 2, 'interval' => 0.01, 'roundForNet' => true], 'totalRounding' => ['decimals' => 2, 'interval' => 0.01, 'roundForNet' => true]]),
        $delete('currency', 'delete a currency', 'currency', $ref['spareCurrency']),
        $create('currency_country_rounding', 'add a country rounding to a currency', 'currency_country_rounding', ['currencyId' => $ref['currency'], 'countryId' => $ref['country'], 'itemRounding' => ['decimals' => 2, 'interval' => 0.01, 'roundForNet' => true], 'totalRounding' => ['decimals' => 2, 'interval' => 0.01, 'roundForNet' => true]]),
        $delete('currency_country_rounding', 'delete a currency\'s country rounding', 'currency_country_rounding', $more['currencyCountryRounding']),
        $update('product_configurator_setting', 'change the foreign configurator setting', 'product_configurator_setting', $more['productConfiguratorSetting'], ['position' => 5]),
        $delete('product_configurator_setting', 'delete the foreign configurator setting', 'product_configurator_setting', $more['productConfiguratorSetting']),
        $update('product_download', 'change the foreign product download', 'product_download', $more['productDownload'], ['position' => 5]),
        $delete('product_download', 'delete the foreign product download', 'product_download', $more['productDownload']),
        // the language is part of a search keyword's primary key: Sync API only for the delete (no entity API route takes it)
        // (the indexer rewrites a product's keywords with new ids: looked up right before the attempt)
        ['lookup' => ['product_search_keyword', $keyword], ...$update('product_search_keyword', 'change the foreign search keyword', 'product_search_keyword', '', ['languageId' => $language, 'ranking' => 1])],
        ['lookup' => ['product_search_keyword', $keyword], 'api' => false, ...$unassign('product_search_keyword', 'delete the foreign search keyword', 'product_search_keyword', ['id' => '', 'languageId' => $language], '', [])],
        $unassign('product_option', 'remove a variant option of the foreign product', 'product_option', ['productId' => $product['foreign'], 'optionId' => $ref['option']], "/api/product/{$product['foreign']}/options/{$ref['option']}", search('product', [$product['foreign']], ['options' => []])),
        $assign('product_property', 'add a property to the foreign product', 'product_property', ['productId' => $product['foreign'], 'optionId' => $ref['spareOption']], search('product', [$product['foreign']], ['properties' => []])),
        $unassign('product_custom_field_set', 'remove the custom field set of the foreign product', 'product_custom_field_set', ['productId' => $product['foreign'], 'customFieldSetId' => $ref['customFieldSet']], "/api/product/{$product['foreign']}/custom-field-sets/{$ref['customFieldSet']}", search('product', [$product['foreign']], ['customFieldSets' => []])),
        $unassign('product_stream_mapping', 'take the foreign product out of a dynamic product group', 'product_stream_mapping', ['productId' => $product['foreign'], 'productStreamId' => $ref['productStream']], "/api/product/{$product['foreign']}/streams/{$ref['productStream']}", search('product', [$product['foreign']], ['streams' => []])),
        $unassign('product_category_tree', 'remove a category tree entry of the foreign product', 'product_category_tree', ['productId' => $product['foreign'], 'categoryId' => $category['foreign']], "/api/product/{$product['foreign']}/categories-ro/{$category['foreign']}", search('product', [$product['foreign']], ['categoriesRo' => []])),
        $delete('product_sorting', 'delete a product sorting', 'product_sorting', $ref['sorting']),
        $update('promotion_discount_prices', 'change the foreign discount\'s currency price', 'promotion_discount_prices', $more['promotionDiscountPrice'], ['price' => 4.0]),
        $delete('promotion_discount_prices', 'delete the foreign discount\'s currency price', 'promotion_discount_prices', $more['promotionDiscountPrice']),
        $update('promotion_sales_channel', 'change the foreign promotion\'s channel assignment', 'promotion_sales_channel', $more['promotionSalesChannel'], ['priority' => 5]),
        $delete('promotion_sales_channel', 'take the foreign promotion out of the foreign channel', 'promotion_sales_channel', $more['promotionSalesChannel']),
        $delete('promotion_setgroup', 'delete the foreign set group', 'promotion_setgroup', $rec['promotionSetgroup']['foreign']),
        $delete('promotion_individual_code', 'delete the foreign individual code', 'promotion_individual_code', $rec['promotionIndividualCode']['foreign']),
        $unassign('promotion_cart_rule', 'remove the foreign promotion\'s cart rule', 'promotion_cart_rule', ['promotionId' => $promotion['foreign'], 'ruleId' => $ref['rule']], "/api/promotion/{$promotion['foreign']}/cart-rules/{$ref['rule']}", search('promotion', [$promotion['foreign']], ['cartRules' => []])),
        $unassign('promotion_order_rule', 'remove the foreign promotion\'s order rule', 'promotion_order_rule', ['promotionId' => $promotion['foreign'], 'ruleId' => $ref['rule']], "/api/promotion/{$promotion['foreign']}/order-rules/{$ref['rule']}", search('promotion', [$promotion['foreign']], ['orderRules' => []])),
        $unassign('promotion_persona_rule', 'remove the foreign promotion\'s persona rule', 'promotion_persona_rule', ['promotionId' => $promotion['foreign'], 'ruleId' => $ref['rule']], "/api/promotion/{$promotion['foreign']}/persona-rules/{$ref['rule']}", search('promotion', [$promotion['foreign']], ['personaRules' => []])),
        $unassign('promotion_persona_customer', 'remove the foreign customer from the foreign promotion\'s persona', 'promotion_persona_customer', ['promotionId' => $promotion['foreign'], 'customerId' => $customer['foreign']], "/api/promotion/{$promotion['foreign']}/persona-customers/{$customer['foreign']}", search('promotion', [$promotion['foreign']], ['personaCustomers' => []])),
        $unassign('promotion_discount_rule', 'remove the foreign discount\'s rule', 'promotion_discount_rule', ['discountId' => $rec['promotionDiscount']['foreign'], 'ruleId' => $ref['rule']], "/api/promotion-discount/{$rec['promotionDiscount']['foreign']}/discount-rules/{$ref['rule']}", search('promotion_discount', [$rec['promotionDiscount']['foreign']], ['discountRules' => []])),
        $unassign('promotion_setgroup_rule', 'remove the foreign set group\'s rule', 'promotion_setgroup_rule', ['setgroupId' => $rec['promotionSetgroup']['foreign'], 'ruleId' => $ref['rule']], "/api/promotion-setgroup/{$rec['promotionSetgroup']['foreign']}/set-group-rules/{$ref['rule']}", search('promotion_setgroup', [$rec['promotionSetgroup']['foreign']], ['setGroupRules' => []])),
        $delete('customer_address', 'delete an address of the foreign customer', 'customer_address', $more['customerAddress']),
        $update('customer_wishlist_product', 'change a product in the foreign wishlist', 'customer_wishlist_product', $more['wishlistProduct'], ['productId' => $product['own']]),
        $delete('customer_wishlist_product', 'delete a product from the foreign wishlist', 'customer_wishlist_product', $more['wishlistProduct']),
        $delete('cms_block', 'delete a block of the foreign layout', 'cms_block', $cms['foreignBlock']),
        $delete('cms_slot', 'delete a slot of the foreign layout', 'cms_slot', $cms['foreignSlot']),
        $update('rule_condition', 'change a condition of an existing rule', 'rule_condition', $more['ruleCondition'], ['position' => 2], search('rule', [$ref['spareRule']], ['conditions' => []])),
        $delete('rule_condition', 'delete a condition of an existing rule', 'rule_condition', $more['ruleCondition'], search('rule', [$ref['spareRule']], ['conditions' => []])),
        $delete('state_machine_history', 'delete the foreign transition', 'state_machine_history', $rec['stateMachineHistory']['foreign']),
        $unassign('sales_channel_currency', 'remove a currency of the foreign channel', 'sales_channel_currency', ['salesChannelId' => $foreign, 'currencyId' => $ref['offeredCurrency']], "/api/sales-channel/$foreign/currencies/{$ref['offeredCurrency']}", search('sales_channel', [$foreign], ['currencies' => []])),
        $assign('sales_channel_country', 'offer a country in the foreign channel', 'sales_channel_country', ['salesChannelId' => $foreign, 'countryId' => $ref['spareCountry']], search('sales_channel', [$foreign], ['countries' => []])),
        $assign('sales_channel_language', 'offer a language in the foreign channel', 'sales_channel_language', ['salesChannelId' => $foreign, 'languageId' => $ref['thirdLanguage']], search('sales_channel', [$foreign], ['languages' => []])),
        $assign('sales_channel_payment_method', 'offer a payment method in the foreign channel', 'sales_channel_payment_method', ['salesChannelId' => $foreign, 'paymentMethodId' => $ref['sparePaymentMethod']], search('sales_channel', [$foreign], ['paymentMethods' => []])),
        $assign('sales_channel_shipping_method', 'offer a shipping method in the foreign channel', 'sales_channel_shipping_method', ['salesChannelId' => $foreign, 'shippingMethodId' => $ref['spareShippingMethod']], search('sales_channel', [$foreign], ['shippingMethods' => []])),
        $unassign('theme_sales_channel', 'take the foreign channel\'s theme away', 'theme_sales_channel', ['themeId' => $rec['theme']['foreign'], 'salesChannelId' => $foreign], "/api/theme/{$rec['theme']['foreign']}/sales-channels/$foreign", search('theme', [$ref['theme'], $rec['theme']['foreign']], ['salesChannels' => []])),
        $endpoint('order_transaction', 'update', 'state transition of the foreign transaction', ['POST', "/api/_action/order_transaction/{$order['transaction']}/state/paid", null], search('order_transaction', [$order['transaction']])),
        $endpoint('order_delivery', 'update', 'state transition of the foreign delivery', ['POST', "/api/_action/order_delivery/{$order['delivery']}/state/ship", null], search('order_delivery', [$order['delivery']])),
        $endpoint('order', 'update', 'state transition of the foreign order (generic route)', ['POST', "/api/_action/state-machine/order/{$order['order']}/state/cancel", null], search('order', [$order['order']])),
    ];
}
