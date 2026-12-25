<?php
declare(strict_types=1);
/*
 * Plugin Name: WPS Ops — QA seeder (token-gated)
 * Description: Runs a project's QA seeder on demand for stage QA, triggerable over HTTP so a
 *              dev (or CI) without a WP-Admin session can re-seed. SKELETON ONLY: the dispatch
 *              endpoint, action switch, no-cache headers and JSON contract are wired up, but each
 *              seeding body is a placeholder stub — a project fills in run/clean/reseed/verify
 *              with its own seeder calls (e.g. delegate to a function in the theme's inc/).
 *              Auth is delegated to wps_ops_gate() (see _ops-auth.php): silently disabled when
 *              STARTER_OPS_TOKEN is absent, so production — which has no token — can never be
 *              seeded through this endpoint.
 *
 * Trigger:  GET https://<stage>/?wps-seed=run     → create seed fixtures
 *           GET https://<stage>/?wps-seed=clean   → trash all seeded fixtures
 *           GET https://<stage>/?wps-seed=reseed  → clean, then run (idempotent QA)
 *           GET https://<stage>/?wps-seed=verify  → read back what was generated
 *           Header: X-WPS-Ops-Token: <STARTER_OPS_TOKEN>
 *           Response: application/json — { ok: bool, action: string, error?: string, ... }
 *
 * CI usage:
 *   curl -fsS -H "X-WPS-Ops-Token: $STARTER_OPS_TOKEN" "https://<stage>/?wps-seed=reseed"
 *   curl -fsS -H "X-WPS-Ops-Token: $STARTER_OPS_TOKEN" "https://<stage>/?wps-seed=verify"
 *
 * How to flesh out: replace each `/* TODO: project seeding *​/` block below with calls into your
 * project's seeder (the seeder typically lives in the theme and is only loaded under
 * is_admin()/WP_CLI, so require it explicitly — see the commented example in handle_run()).
 */

if (!defined('ABSPATH')) {
    return;
}

if (!class_exists('WPS_Seed')):

final class WPS_Seed {

    /** Query var that triggers the endpoint: GET ?wps-seed=<action>. */
    private const QUERY_VAR = 'wps-seed';

    public static function init(): void {
        // wp_loaded fires after the theme is fully set up, so the project's seeder
        // and its theme dependencies all exist by now.
        add_action('wp_loaded', [self::class, 'dispatch'], 99);
    }

    /**
     * Token-gated dispatch endpoint. Routes ?wps-seed=<action> to a handler and emits the
     * JSON contract. Auth and the unconfigured/no-op case are handled by wps_ops_gate().
     */
    public static function dispatch(): void {
        if (!isset($_GET[self::QUERY_VAR])) {
            return;
        }

        // Auth contract: unconfigured token → invisible (return); bad token → 403 + exit.
        if (!wps_ops_gate()) {
            return;
        }

        // Never let a page cache store a seeder response (stale ok/forbidden, etc.).
        nocache_headers();

        // Seeding (PDF/DOCX generation, bulk inserts, etc.) can be slow — give it room.
        @set_time_limit(180);

        $action = sanitize_key((string) $_GET[self::QUERY_VAR]);

        switch ($action) {
            case 'run':
                wp_send_json(self::handle_run());
                break;

            case 'clean':
                wp_send_json(self::handle_clean());
                break;

            case 'reseed':
                wp_send_json(self::handle_reseed());
                break;

            case 'verify':
                wp_send_json(self::handle_verify());
                break;

            default:
                wp_send_json([
                    'ok'     => false,
                    'action' => $action,
                    'error'  => "unknown action '{$action}' — use run|clean|reseed|verify",
                ], 400);
        }
    }

    /**
     * Create seed fixtures.
     *
     * @return array{ok:bool,action:string,note?:string} JSON contract payload.
     */
    private static function handle_run(): array {
        /* TODO: project seeding — create your fixtures here.
         *
         * The seeder usually lives in the theme and is only loaded under is_admin()/WP_CLI,
         * so pull it in explicitly before calling it, e.g.:
         *
         *     $seed_file = get_template_directory() . '/inc/seed-requests.php';
         *     if (!function_exists('wps_seed_run_all') && is_readable($seed_file)) {
         *         require_once $seed_file;
         *     }
         *     if (!function_exists('wps_seed_run_all')) {
         *         return ['ok' => false, 'action' => 'run', 'error' => 'seeder functions unavailable'];
         *     }
         *     return ['ok' => true, 'action' => 'run', 'result' => wps_seed_run_all()];
         */
        return [
            'ok'     => true,
            'action' => 'run',
            'note'   => 'not implemented — fill in WPS_Seed::handle_run()',
        ];
    }

    /**
     * Trash all seeded fixtures.
     *
     * @return array{ok:bool,action:string,note?:string} JSON contract payload.
     */
    private static function handle_clean(): array {
        /* TODO: project seeding — remove the fixtures created by handle_run(). */
        return [
            'ok'     => true,
            'action' => 'clean',
            'note'   => 'not implemented — fill in WPS_Seed::handle_clean()',
        ];
    }

    /**
     * Clean then run — idempotent re-seed for repeatable QA runs.
     *
     * @return array{ok:bool,action:string,clean?:array,run?:array} JSON contract payload.
     */
    private static function handle_reseed(): array {
        /* TODO: project seeding — typically: clean first, then run.
         *
         *     $clean = self::handle_clean();
         *     $run   = self::handle_run();
         *     return ['ok' => $clean['ok'] && $run['ok'], 'action' => 'reseed',
         *             'clean' => $clean, 'run' => $run];
         */
        return [
            'ok'     => true,
            'action' => 'reseed',
            'note'   => 'not implemented — fill in WPS_Seed::handle_reseed()',
        ];
    }

    /**
     * Read back what was seeded, so QA/CI can confirm the fixtures actually exist
     * (not just that seeding returned without error).
     *
     * @return array{ok:bool,action:string,count?:int,note?:string} JSON contract payload.
     */
    private static function handle_verify(): array {
        /* TODO: project seeding — query the seeded records and report a summary, e.g.:
         *
         *     $ids = get_posts([
         *         'post_type'   => 'your_cpt',
         *         'post_status' => 'any',
         *         'numberposts' => -1,
         *         'fields'      => 'ids',
         *         'meta_key'    => '_wps_seeded_example',
         *         'meta_value'  => '1',
         *     ]);
         *     return ['ok' => true, 'action' => 'verify', 'count' => count($ids), 'seeded' => $ids];
         */
        return [
            'ok'     => true,
            'action' => 'verify',
            'count'  => 0,
            'note'   => 'not implemented — fill in WPS_Seed::handle_verify()',
        ];
    }
}

WPS_Seed::init();

endif;
