<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

namespace tool_moodiymobile;

/**
 * Tests for tool_moodiymobile utility helpers.
 *
 * @package    tool_moodiymobile
 * @category   test
 * @copyright   2025-2026 MoodiyCloud <support@moodiycloud.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_moodiymobile\utility
 */
final class utility_test extends \advanced_testcase {
    /**
     * Allowed keys should match the configured component map.
     */
    public function test_get_allowed_airnotifier_keys_returns_setting_component_keys(): void {
        $this->assertSame(array_keys(utility::SETTING_COMPONENTS), utility::get_allowed_airnotifier_keys());
    }

    /**
     * Unknown payload keys should be dropped before storage.
     */
    public function test_normalize_airnotifier_settings_filters_unknown_keys(): void {
        $settings = [
            'airnotifieraccesskey' => 'secret',
            'androidappid' => 'com.example.app',
            'unexpected' => 'ignore-me',
        ];

        $normalized = utility::normalize_airnotifier_settings($settings);

        $this->assertSame([
            'airnotifieraccesskey' => 'secret',
            'androidappid' => 'com.example.app',
        ], $normalized);
    }

    /**
     * Provider covering the supported decode input types.
     *
     * @return array<string, array{0:mixed, 1:array}>
     */
    public static function decode_airnotifier_settings_provider(): array {
        return [
            'array input' => [
                [
                    'airnotifieraccesskey' => 'abc',
                    'androidappid' => 'com.example.app',
                    'skipme' => 'ignored',
                ],
                [
                    'airnotifieraccesskey' => 'abc',
                    'androidappid' => 'com.example.app',
                ],
            ],
            'object input' => [
                (object)[
                    'airnotifieraccesskey' => 'abc',
                    'androidappid' => 'com.example.app',
                    'skipme' => 'ignored',
                ],
                [
                    'airnotifieraccesskey' => 'abc',
                    'androidappid' => 'com.example.app',
                ],
            ],
            'json input' => [
                '{"airnotifieraccesskey":"abc","androidappid":"com.example.app","skipme":"ignored"}',
                [
                    'airnotifieraccesskey' => 'abc',
                    'androidappid' => 'com.example.app',
                ],
            ],
            'invalid json' => [
                '{invalid-json}',
                [],
            ],
            'unsupported type' => [
                42,
                [],
            ],
        ];
    }

    /**
     * Decoding should normalise all supported payload shapes.
     *
     * @dataProvider decode_airnotifier_settings_provider
     * @param mixed $input
     * @param array $expected
     */
    public function test_decode_airnotifier_settings_handles_supported_input_types($input, array $expected): void {
        $this->assertSame($expected, utility::decode_airnotifier_settings($input));
    }

    /**
     * Stored payloads should be normalised and sorted before persistence.
     */
    public function test_store_airnotifier_settings_persists_sorted_normalized_json(): void {
        $this->resetAfterTest(true);

        utility::store_airnotifier_settings([
            'androidappid' => 'com.example.android',
            'unexpected' => 'ignored',
            'airnotifieraccesskey' => 'secret',
        ]);

        $stored = get_config('tool_moodiymobile', 'airnotifiersetting');

        $this->assertSame(
            '{"airnotifieraccesskey":"secret","androidappid":"com.example.android"}',
            $stored
        );
    }

    /**
     * Timestamp metadata used for signed callbacks must not be stored as plugin settings.
     */
    public function test_store_airnotifier_settings_ignores_timestamp_metadata(): void {
        $this->resetAfterTest(true);

        utility::store_airnotifier_settings([
            'airnotifieraccesskey' => 'secret',
            'timestamp' => time(),
        ]);

        $stored = get_config('tool_moodiymobile', 'airnotifiersetting');

        $this->assertSame('{"airnotifieraccesskey":"secret"}', $stored);
    }

    /**
     * Internal-site detection should follow the shared registration helper contract with fallback.
     */
    public function test_is_internal_site_handles_missing_and_present_forced_plugin_settings(): void {
        global $CFG;

        $this->resetAfterTest(true);

        unset($CFG->forced_plugin_settings);
        $this->assertFalse(utility::is_internal_site());

        $CFG->forced_plugin_settings = [];
        $this->assertFalse(utility::is_internal_site());

        $CFG->forced_plugin_settings = ['auth_maintenance' => []];
        $this->assertTrue(utility::is_internal_site());
    }

    /**
     * Timestamp validation should stay available even during mixed-version plugin rollouts.
     */
    public function test_is_fresh_callback_timestamp_enforces_window(): void {
        $this->assertTrue(utility::is_fresh_callback_timestamp(time()));
        $this->assertTrue(utility::is_fresh_callback_timestamp((string) time()));
        $this->assertFalse(utility::is_fresh_callback_timestamp(time() - 901));
        $this->assertFalse(utility::is_fresh_callback_timestamp(time() + 1));
        $this->assertFalse(utility::is_fresh_callback_timestamp('-1'));
        $this->assertFalse(utility::is_fresh_callback_timestamp('not-a-timestamp'));
        $this->assertFalse(utility::is_fresh_callback_timestamp(null));
    }

    /**
     * The stale timestamp callback contract should stay stable even without the shared helper.
     */
    public function test_stale_timestamp_error_response_matches_callback_contract(): void {
        $this->assertSame([
            'status' => 'error',
            'message' => 'Stale timestamp',
        ], utility::stale_timestamp_error_response());
    }

    /**
     * Applying settings should write values to the right config component.
     */
    public function test_apply_airnotifier_settings_writes_to_expected_components(): void {
        $this->resetAfterTest(true);
        set_config('enabled', 0, 'tool_moodiymobile');

        utility::apply_airnotifier_settings([
            'airnotifieraccesskey' => 'secret',
            'airnotifierurl' => 'https://push.example.test',
            'androidappid' => 'com.example.android',
            'iosappid' => '123456',
        ]);

        $this->assertSame('secret', get_config('moodle', 'airnotifieraccesskey'));
        $this->assertSame('https://push.example.test', get_config('moodle', 'airnotifierurl'));
        $this->assertSame('com.example.android', get_config('tool_mobile', 'androidappid'));
        $this->assertSame('123456', get_config('tool_mobile', 'iosappid'));
        $this->assertSame('0', get_config('tool_moodiymobile', 'enabled'));
    }

    /**
     * Branding application is a no-op when no Airnotifier access key is configured.
     */
    public function test_apply_airnotifier_branding_is_noop_without_access_key(): void {
        $this->resetAfterTest(true);

        unset_config('airnotifieraccesskey');
        unset_config('androidappid', 'tool_mobile');

        $this->assertFalse(utility::apply_airnotifier_branding());
        $this->assertFalse(get_config('tool_mobile', 'androidappid'));
    }

    /**
     * Branding application must not clobber admin-configured tool_mobile branding with the
     * plugin defaults when no branding payload has been staged on the plugin config.
     */
    public function test_apply_airnotifier_branding_is_noop_without_staged_branding(): void {
        $this->resetAfterTest(true);

        // A live access key exists, but no branding payload was staged on the plugin config.
        set_config('airnotifieraccesskey', 'box-minted-key');
        set_config('airnotifierappname', 'provider-owned-name');
        unset_config('airnotifiersetting', 'tool_moodiymobile');

        // An admin has already configured their own tool_mobile branding.
        set_config('androidappid', 'com.admin.custom', 'tool_mobile');
        set_config('iosappid', '111222333', 'tool_mobile');

        // No staged branding => no-op, so the admin branding survives untouched.
        $this->assertFalse(utility::apply_airnotifier_branding());
        $this->assertSame('com.admin.custom', get_config('tool_mobile', 'androidappid'));
        $this->assertSame('111222333', get_config('tool_mobile', 'iosappid'));
        // The live access key is never altered by a no-op branding call.
        $this->assertSame('box-minted-key', get_config('moodle', 'airnotifieraccesskey'));
    }

    /**
     * Branding application must not clobber admin-configured tool_mobile branding when the
     * staged payload contains only the Airnotifier identity fields.
     */
    public function test_apply_airnotifier_branding_is_noop_with_identity_only_payload(): void {
        $this->resetAfterTest(true);

        // A live access key exists, but only identity fields were staged on the plugin config.
        set_config('airnotifieraccesskey', 'box-minted-key');
        set_config('airnotifierappname', 'provider-owned-name');
        utility::store_airnotifier_settings([
            'airnotifieraccesskey' => 'staged-key',
            'airnotifierappname' => 'staged-name',
        ]);

        // An admin has already configured their own tool_mobile branding.
        set_config('androidappid', 'com.admin.custom', 'tool_mobile');
        set_config('iosappid', '111222333', 'tool_mobile');

        // Identity-only staged payload => no-op, so the admin branding survives untouched.
        $this->assertFalse(utility::apply_airnotifier_branding());
        $this->assertSame('com.admin.custom', get_config('tool_mobile', 'androidappid'));
        $this->assertSame('111222333', get_config('tool_mobile', 'iosappid'));
        // The live identity fields are never altered by a no-op branding call.
        $this->assertSame('box-minted-key', get_config('moodle', 'airnotifieraccesskey'));
        $this->assertSame('provider-owned-name', get_config('moodle', 'airnotifierappname'));
    }

    /**
     * Branding application writes the live mobile-app keys named by the stored payload, while
     * keeping the already-configured access key authoritative; absent keys keep their current
     * values, which on a fresh test site are Moodle's install defaults.
     */
    public function test_apply_airnotifier_branding_applies_stored_branding_over_defaults(): void {
        $this->resetAfterTest(true);

        // Simulate the agentless Premium path: the access key was written straight to core
        // config via cfg.php, and branding was staged on the plugin config.
        set_config('airnotifieraccesskey', 'box-minted-key');
        set_config('airnotifierappname', 'provider-owned-name');
        utility::store_airnotifier_settings([
            'airnotifierappname' => 'commoodiyclient',
            'androidappid' => 'com.moodiy.client',
            'iosappid' => '987654321',
        ]);

        $this->assertTrue(utility::apply_airnotifier_branding());

        // Access key already on the box stays authoritative (never overwritten by the payload).
        $this->assertSame('box-minted-key', get_config('moodle', 'airnotifieraccesskey'));
        // Stored branding is applied.
        $this->assertSame('provider-owned-name', get_config('moodle', 'airnotifierappname'));
        $this->assertSame('com.moodiy.client', get_config('tool_mobile', 'androidappid'));
        $this->assertSame('987654321', get_config('tool_mobile', 'iosappid'));
        // Keys absent from the stored payload keep their current values, which on a fresh test
        // site are Moodle's install defaults (equal to the plugin defaults).
        $this->assertSame(
            utility::DEFAULTSETTING_AIRNOTIFIER['setuplink'],
            get_config('tool_mobile', 'setuplink')
        );
        $this->assertSame(
            utility::DEFAULTSETTING_AIRNOTIFIER['forcedurlscheme'],
            get_config('tool_mobile', 'forcedurlscheme')
        );
    }

    /**
     * A connection-only staged payload stages no branding, so branding application is a no-op.
     */
    public function test_apply_airnotifier_branding_is_noop_with_connection_only_payload(): void {
        $this->resetAfterTest(true);

        set_config('airnotifieraccesskey', 'box-minted-key');
        set_config('airnotifierappname', 'provider-owned-name');
        set_config('airnotifierurl', 'https://push.admin.test');
        set_config('airnotifierport', '8443');
        set_config('airnotifiermobileappname', 'com.admin.mobile');
        set_config('androidappid', 'com.admin.custom', 'tool_mobile');
        set_config('iosappid', '111222333', 'tool_mobile');
        set_config('setuplink', 'https://admin.example.test/setup', 'tool_mobile');
        set_config('forcedurlscheme', 'adminscheme', 'tool_mobile');

        utility::store_airnotifier_settings([
            'airnotifieraccesskey' => 'staged-key',
            'airnotifierurl' => 'https://push.staged.test',
            'airnotifierport' => '9443',
        ]);

        $this->assertFalse(utility::apply_airnotifier_branding());
        $this->assertSame('box-minted-key', get_config('moodle', 'airnotifieraccesskey'));
        $this->assertSame('provider-owned-name', get_config('moodle', 'airnotifierappname'));
        $this->assertSame('https://push.admin.test', get_config('moodle', 'airnotifierurl'));
        $this->assertSame('8443', get_config('moodle', 'airnotifierport'));
        $this->assertSame('com.admin.mobile', get_config('moodle', 'airnotifiermobileappname'));
        $this->assertSame('com.admin.custom', get_config('tool_mobile', 'androidappid'));
        $this->assertSame('111222333', get_config('tool_mobile', 'iosappid'));
        $this->assertSame('https://admin.example.test/setup', get_config('tool_mobile', 'setuplink'));
        $this->assertSame('adminscheme', get_config('tool_mobile', 'forcedurlscheme'));
    }

    /**
     * A partly staged branding payload writes only the fields it names and keeps the rest.
     */
    public function test_apply_airnotifier_branding_keeps_fields_a_partial_payload_does_not_name(): void {
        $this->resetAfterTest(true);

        set_config('airnotifieraccesskey', 'box-minted-key');
        set_config('airnotifierappname', 'provider-owned-name');
        set_config('airnotifierurl', 'https://push.admin.test');
        set_config('airnotifierport', '8443');
        set_config('airnotifiermobileappname', 'com.admin.mobile');
        set_config('androidappid', 'com.admin.custom', 'tool_mobile');
        set_config('iosappid', '111222333', 'tool_mobile');
        set_config('setuplink', 'https://admin.example.test/setup', 'tool_mobile');
        set_config('forcedurlscheme', 'adminscheme', 'tool_mobile');

        utility::store_airnotifier_settings([
            'airnotifieraccesskey' => 'staged-key',
            'androidappid' => 'com.moodiy.client',
        ]);

        $this->assertTrue(utility::apply_airnotifier_branding());
        $this->assertSame('com.moodiy.client', get_config('tool_mobile', 'androidappid'));
        $this->assertSame('111222333', get_config('tool_mobile', 'iosappid'));
        $this->assertSame('https://admin.example.test/setup', get_config('tool_mobile', 'setuplink'));
        $this->assertSame('adminscheme', get_config('tool_mobile', 'forcedurlscheme'));
        $this->assertSame('com.admin.mobile', get_config('moodle', 'airnotifiermobileappname'));
        $this->assertSame('https://push.admin.test', get_config('moodle', 'airnotifierurl'));
        $this->assertSame('8443', get_config('moodle', 'airnotifierport'));
        $this->assertSame('box-minted-key', get_config('moodle', 'airnotifieraccesskey'));
        $this->assertSame('provider-owned-name', get_config('moodle', 'airnotifierappname'));
    }

    /**
     * An identity-plus-branding payload applies the branding fields while keeping the identity pair.
     */
    public function test_apply_airnotifier_branding_applies_branding_from_identity_and_branding_payload(): void {
        $this->resetAfterTest(true);

        set_config('airnotifieraccesskey', 'box-minted-key');
        set_config('airnotifierappname', 'provider-owned-name');
        set_config('androidappid', 'com.admin.custom', 'tool_mobile');
        set_config('iosappid', '111222333', 'tool_mobile');

        utility::store_airnotifier_settings([
            'airnotifieraccesskey' => 'staged-key',
            'airnotifierappname' => 'staged-name',
            'airnotifiermobileappname' => 'com.moodiy.mobile',
            'androidappid' => 'com.moodiy.client',
            'iosappid' => '987654321',
        ]);

        $this->assertTrue(utility::apply_airnotifier_branding());
        $this->assertSame('com.moodiy.mobile', get_config('moodle', 'airnotifiermobileappname'));
        $this->assertSame('com.moodiy.client', get_config('tool_mobile', 'androidappid'));
        $this->assertSame('987654321', get_config('tool_mobile', 'iosappid'));
        $this->assertSame('box-minted-key', get_config('moodle', 'airnotifieraccesskey'));
        $this->assertSame('provider-owned-name', get_config('moodle', 'airnotifierappname'));
    }

    /**
     * Branding fields that should each trigger branding application on their own.
     *
     * @return array<string, array{0:string, 1:?string, 2:string}>
     */
    public static function branding_field_provider(): array {
        return [
            'airnotifiermobileappname' => ['airnotifiermobileappname', null, 'com.moodiy.mobile'],
            'androidappid' => ['androidappid', 'tool_mobile', 'com.moodiy.client'],
            'iosappid' => ['iosappid', 'tool_mobile', '987654321'],
            'setuplink' => ['setuplink', 'tool_mobile', 'https://staged.example.test/setup'],
            'forcedurlscheme' => ['forcedurlscheme', 'tool_mobile', 'moodiyscheme'],
        ];
    }

    /**
     * Each staged branding field on its own should apply and leave every other live field untouched.
     *
     * @dataProvider branding_field_provider
     * @param string $field
     * @param string|null $component
     * @param string $value
     */
    public function test_apply_airnotifier_branding_applies_a_single_staged_branding_field(
        string $field,
        ?string $component,
        string $value
    ): void {
        $this->resetAfterTest(true);

        $liveconfig = [
            [null, 'airnotifieraccesskey', 'box-minted-key'],
            [null, 'airnotifierappname', 'provider-owned-name'],
            [null, 'airnotifierurl', 'https://push.admin.test'],
            [null, 'airnotifierport', '8443'],
            [null, 'airnotifiermobileappname', 'com.admin.mobile'],
            ['tool_mobile', 'androidappid', 'com.admin.custom'],
            ['tool_mobile', 'iosappid', '111222333'],
            ['tool_mobile', 'setuplink', 'https://admin.example.test/setup'],
            ['tool_mobile', 'forcedurlscheme', 'adminscheme'],
        ];
        foreach ($liveconfig as [$rowcomponent, $rowname, $rowvalue]) {
            set_config($rowname, $rowvalue, $rowcomponent);
        }

        utility::store_airnotifier_settings([
            'airnotifieraccesskey' => 'staged-key',
            $field => $value,
        ]);

        $this->assertTrue(utility::apply_airnotifier_branding());
        $this->assertSame($value, get_config($component ?? 'moodle', $field));

        foreach ($liveconfig as [$rowcomponent, $rowname, $rowvalue]) {
            if ($rowname !== $field) {
                $this->assertSame($rowvalue, get_config($rowcomponent ?? 'moodle', $rowname));
            }
        }
    }

    /**
     * SQL Server locks the same bound pair without unsupported FOR UPDATE syntax.
     */
    public function test_pair_lock_uses_sql_server_transaction_hints(): void {
        global $DB;
        $original = $DB;
        $driver = $this->createMock(\moodle_database::class);
        $driver->expects($this->once())->method('is_transaction_started')->willReturn(true);
        $driver->expects($this->once())->method('get_dbfamily')->willReturn('mssql');
        $rows = ['airnotifierappname' => (object)['name' => 'airnotifierappname', 'value' => 'fixture']];
        $driver->expects($this->once())->method('get_records_sql')->willReturnCallback(
            function ($sql, $params) use ($rows): array {
                $this->assertStringNotContainsString('FOR UPDATE', $sql);
                $this->assertStringContainsString('WITH (UPDLOCK, HOLDLOCK)', $sql);
                $this->assertStringContainsString('ORDER BY name', $sql);
                $this->assertSame(['airnotifieraccesskey', 'airnotifierappname'], $params);
                return $rows;
            }
        );
        $DB = $driver;
        try {
            $this->assertSame($rows, utility::lock_airnotifier_pair());
        } finally {
            $DB = $original;
        }
    }

    /**
     * Complete pair writes require their own physical commit; partial branding retains nested behavior.
     */
    public function test_complete_pair_refuses_outer_transaction_before_writes(): void {
        global $DB;
        $this->resetAfterTest(true);
        $before = $DB->get_records_menu('config', [], '', 'name,value');
        $outer = $DB->start_delegated_transaction();
        $this->assertTrue($DB->is_transaction_started());
        try {
            utility::apply_airnotifier_settings(['airnotifieraccesskey' => 'fixture-new-key',
                'airnotifierappname' => 'fixture-new-app']);
            $this->fail('An outer transaction cannot own the complete pair cache boundary.');
        } catch (\dml_transaction_exception $expected) {
            $this->assertSame($before, $DB->get_records_menu('config', [], '', 'name,value'));
        }
        utility::apply_airnotifier_settings(['androidappid' => 'com.fixture.partial']);
        $this->assertSame('com.fixture.partial', get_config('tool_mobile', 'androidappid'));
        $outer->allow_commit();
    }

    /**
     * Internal hosted sites should be enabled after a valid Airnotifier key arrives.
     */
    public function test_enable_internal_site_with_airnotifier_enables_internal_sites_with_key(): void {
        global $CFG;

        $this->resetAfterTest(true);
        set_config('enabled', 0, 'tool_moodiymobile');
        $CFG->forced_plugin_settings = ['auth_maintenance' => []];

        // Admin has configured custom mobile-app branding; no branding payload is staged
        // on the plugin config.
        set_config('androidappid', 'com.admin.custom', 'tool_mobile');

        utility::enable_internal_site_with_airnotifier([
            'airnotifieraccesskey' => 'secret',
        ]);

        $this->assertSame('1', get_config('tool_moodiymobile', 'enabled'));
        // The live access key the box received is set.
        $this->assertSame('secret', get_config('moodle', 'airnotifieraccesskey'));
        // No branding was staged, so branding is a no-op: the admin-configured branding is
        // NOT clobbered by the plugin/Moodle defaults.
        $this->assertSame('com.admin.custom', get_config('tool_mobile', 'androidappid'));
        $this->assertDebuggingCalled(
            'tool_moodiymobile auto-enabled via signed Airnotifier callback for internal hosted site.',
            DEBUG_DEVELOPER
        );
    }

    /**
     * Enabling an internal hosted site also applies any staged mobile-app branding.
     */
    public function test_enable_internal_site_with_airnotifier_applies_staged_branding(): void {
        global $CFG;

        $this->resetAfterTest(true);
        $this->preventResetByRollback();
        set_config('enabled', 0, 'tool_moodiymobile');
        $CFG->forced_plugin_settings = ['auth_maintenance' => []];

        // Branding staged on the plugin config (agentless Premium provisioning path).
        utility::store_airnotifier_settings([
            'airnotifierappname' => 'commoodiyclient',
            'androidappid' => 'com.moodiy.client',
            'iosappid' => '987654321',
        ]);

        utility::enable_internal_site_with_airnotifier([
            'airnotifieraccesskey' => 'secret',
        ]);

        $this->assertSame('1', get_config('tool_moodiymobile', 'enabled'));
        $this->assertSame('secret', get_config('moodle', 'airnotifieraccesskey'));
        // Staged branding is applied to the live mobile-app config.
        $this->assertSame('commoodiyclient', get_config('moodle', 'airnotifierappname'));
        $this->assertSame('com.moodiy.client', get_config('tool_mobile', 'androidappid'));
        $this->assertSame('987654321', get_config('tool_mobile', 'iosappid'));
        $this->assertDebuggingCalled(
            'tool_moodiymobile auto-enabled via signed Airnotifier callback for internal hosted site.',
            DEBUG_DEVELOPER
        );
    }

    /**
     * Internal hosted sites should not be enabled without an Airnotifier key.
     */
    public function test_enable_internal_site_with_airnotifier_requires_key(): void {
        global $CFG;

        $this->resetAfterTest(true);
        set_config('enabled', 0, 'tool_moodiymobile');
        $CFG->forced_plugin_settings = ['auth_maintenance' => []];

        utility::enable_internal_site_with_airnotifier([
            'airnotifieraccesskey' => ' ',
        ]);

        $this->assertSame('0', get_config('tool_moodiymobile', 'enabled'));
    }

    /**
     * Internal hosted sites should not be enabled if the callback omits the Airnotifier key.
     */
    public function test_enable_internal_site_with_airnotifier_handles_missing_key(): void {
        global $CFG;

        $this->resetAfterTest(true);
        set_config('enabled', 0, 'tool_moodiymobile');
        $CFG->forced_plugin_settings = ['auth_maintenance' => []];

        utility::enable_internal_site_with_airnotifier([
            'androidappid' => 'com.example.app',
        ]);

        $this->assertSame('0', get_config('tool_moodiymobile', 'enabled'));
    }

    /**
     * External sites should not be auto-enabled by an Airnotifier settings callback.
     */
    public function test_enable_internal_site_with_airnotifier_does_not_enable_external_sites(): void {
        global $CFG;

        $this->resetAfterTest(true);
        set_config('enabled', 0, 'tool_moodiymobile');
        $CFG->forced_plugin_settings = [];

        utility::enable_internal_site_with_airnotifier([
            'airnotifieraccesskey' => 'secret',
        ]);

        $this->assertSame('0', get_config('tool_moodiymobile', 'enabled'));
    }

    /**
     * Resetting settings should restore defaults and optionally clear the URL scheme.
     */
    public function test_reset_airnotifier_settings_restores_defaults_and_can_clear_forcedurlscheme(): void {
        $this->resetAfterTest(true);
        set_config('enabled', 1, 'tool_moodiymobile');

        utility::apply_airnotifier_settings([
            'airnotifieraccesskey' => 'secret',
            'forcedurlscheme' => 'customscheme',
        ]);

        utility::reset_airnotifier_settings(true);

        $this->assertSame('', get_config('moodle', 'airnotifieraccesskey'));
        $this->assertSame(
            utility::DEFAULTSETTING_AIRNOTIFIER['airnotifierurl'],
            get_config('moodle', 'airnotifierurl')
        );
        $this->assertSame(
            utility::DEFAULTSETTING_AIRNOTIFIER['androidappid'],
            get_config('tool_mobile', 'androidappid')
        );
        $this->assertFalse(get_config('tool_mobile', 'forcedurlscheme'));
        $this->assertSame('1', get_config('tool_moodiymobile', 'enabled'));
    }
}
