<?php
/* Copyright (C) 2026 EVARISK <technique@evarisk.com>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program.  If not, see <https://www.gnu.org/licenses/>.
 */

/**
 * \file    lib/reedcrm_features.lib.php
 * \ingroup reedcrm
 * \brief   Features of ReedCRM: the parts of the application each entity turns on or off (ReedCRM > Modules).
 *
 *          The page, the menus, the tabs and the pages answering that their feature is off come from Saturne, which reads
 *          the declaration below: see saturne/lib/feature.lib.php for the values of a feature. What ReedCRM adds to the
 *          cards of the others (banners, columns, buttons) and its scheduled jobs ask the functions at the end.
 *
 *          What belongs to no feature is always there: the home page, the to-do board, the CardPro and its relaunches, the
 *          models of projects and proposals. So is the follow-up of the Documents Uniques, an option of the settings page
 *          (REEDCRM_DU_FOLLOWUP_ENABLED) that is not made for the customers.
 */

/**
 * Features of ReedCRM, by key
 *
 * @return array<string, array<string, mixed>>
 */
function reedcrm_features(): array
{
    return [
        'opportunity' => [
            'group'     => 'sell',
            'icon'      => 'fas fa-project-diagram',
            'dolibarr'  => 'project',
            'pages'     => [
                'view/opportunity_kanban.php',
                'view/quickcreation.php',
                'view/opportunity_stats.php',
                'view/closed_projects.php',
                'view/reedcrmimport.php',
                'view/reedcrm_imported_projects.php',
            ],
            'links'     => ['/saturne/view/saturne_list.php?object_type=project'],
            'setup'     => 'admin/setup.php',
            'essential' => true,
        ],
        'calllist' => [
            'group'     => 'sell',
            'icon'      => 'fas fa-headset',
            'requires'  => ['opportunity'],
            'pages'     => [
                '/saturne/view/saturne_list.php?object_type=call_list',
                'view/call_list_card.php',
                'view/call_list_list.php',
                'view/frontend/pwa_call_list.php',
                'admin/call_list.php',
            ],
            'setup'     => 'admin/call_list.php',
            'essential' => true,
        ],
        'mobileapp' => [
            'group'    => 'sell',
            'icon'     => 'fas fa-mobile-alt',
            'requires' => ['opportunity'],
            'pages'    => ['view/frontend/', 'admin/App-ReedCRM.php'],
            'setup'    => 'admin/App-ReedCRM.php',
        ],
        'map' => [
            'group' => 'sell',
            'icon'  => 'fas fa-map-marked-alt',
            'pages' => ['view/map.php', 'view/address_card.php', 'view/frontend/pwa_geoloc.php'],
        ],
        'telephony' => [
            'group' => 'followUp',
            'icon'  => 'fas fa-phone-volume',
            'pages' => [
                'view/telephony_dashboard.php',
                'view/thirdparty_calls.php',
                'view/caller_contact.php',
                'admin/call_notifications.php',
            ],
            'setup' => 'admin/call_notifications.php',
        ],
        'ticketfollowup' => [
            'group'    => 'followUp',
            'icon'     => 'fas fa-ticket-alt',
            'dolibarr' => 'ticket',
            'pages'    => [
                'view/ticket_dashboard.php',
                'view/ticket_money.php',
                'view/ticket_tech.php',
                'view/frontend/pwa_tickets.php',
                'admin/ticket.php',
            ],
            'setup'    => 'admin/ticket.php',
        ],
        'shipment' => [
            'group'    => 'followUp',
            'icon'     => 'fas fa-dolly',
            'dolibarr' => 'expedition',
            'pages'    => ['expedition_list.php'],
        ],
        'newsletter' => [
            'group' => 'followUp',
            'icon'  => 'fas fa-envelope-open-text',
            'pages' => ['/saturne/view/saturne_list.php?object_type=newsletter', 'view/newsletter/', 'admin/newsletter.php'],
            'setup' => 'admin/newsletter.php',
        ],
        'pocket' => [
            'group' => 'followUp',
            'icon'  => 'fas fa-microphone',
            'pages' => ['view/pocketrecording/', 'admin/pocket.php'],
            'setup' => 'admin/pocket.php',
        ],
        'billinggaps' => [
            'group'    => 'billing',
            'icon'     => 'fas fa-search-dollar',
            'dolibarr' => 'invoice',
            'pages'    => ['view/billinggaps_list.php', 'view/signedunbilled_list.php'],
        ],
        'recurringinvoice' => [
            'group'    => 'billing',
            'icon'     => 'fas fa-calendar-check',
            'dolibarr' => 'invoice',
            'pages'    => ['view/recurringinvoicefollowup_list.php', 'view/recurringinvoicefollowup_card.php'],
            'links'    => ['/compta/facture/invoicetemplate_list.php'],
        ],
        'sepamandate' => [
            'group'    => 'billing',
            'icon'     => 'fas fa-university',
            'dolibarr' => 'prelevement',
            'pages'    => ['view/sepamandate_check.php'],
        ],
        'datatools' => [
            'group' => 'billing',
            'icon'  => 'fas fa-database',
            'pages' => ['view/reedcrmtools.php'],
        ],
        'salesdashboard' => [
            'group'     => 'steer',
            'icon'      => 'fas fa-chart-line',
            'pages'     => ['view/sales_dashboard.php', 'admin/sales_goals.php'],
            'setup'     => 'admin/sales_goals.php',
            'essential' => true,
        ],
        'directiondashboard' => [
            'group' => 'steer',
            'icon'  => 'fas fa-chess-king',
            'pages' => ['view/direction_dashboard.php'],
        ],
    ];
}

/**
 * Groups of the Modules page, in their order
 *
 * @return array<string, string> Translation key of the title by group
 */
function reedcrm_feature_groups(): array
{
    return [
        'sell'     => 'ReedcrmFeatureGroupSell',
        'followUp' => 'ReedcrmFeatureGroupCustomers',
        'billing'  => 'ReedcrmFeatureGroupBilling',
        'steer'    => 'ReedcrmFeatureGroupSteering',
    ];
}

/**
 * Records of each feature in the current entity, telling the ones nobody uses. A feature showing the records of the others
 * (dashboards, map, mobile app) is not counted: it is never called unused
 *
 * @return array<string, string[]> SQL of the queries counting them, from its FROM, by feature
 */
function reedcrm_feature_usage_sources(): array
{
    global $conf;

    $entity = (int) $conf->entity;
    $prefix = MAIN_DB_PREFIX . 'reedcrm_';

    return [
        'opportunity'      => ['FROM ' . MAIN_DB_PREFIX . "projet WHERE entity = $entity AND usage_opportunity = 1"],
        'calllist'         => ["FROM {$prefix}call_list WHERE entity = $entity"],
        'telephony'        => ["FROM {$prefix}phone_call WHERE entity = $entity"],
        'ticketfollowup'   => ['FROM ' . MAIN_DB_PREFIX . "ticket WHERE entity = $entity"],
        'shipment'         => ['FROM ' . MAIN_DB_PREFIX . "expedition WHERE entity = $entity"],
        'newsletter'       => ["FROM {$prefix}newsletter WHERE entity = $entity"],
        'pocket'           => ["FROM {$prefix}pocket_recording WHERE entity = $entity"],
        'recurringinvoice' => ["FROM {$prefix}facturerec_followup WHERE entity = $entity"],
        'sepamandate'      => ['FROM ' . MAIN_DB_PREFIX . 'societe_rib AS r INNER JOIN ' . MAIN_DB_PREFIX . "societe AS s ON s.rowid = r.fk_soc WHERE s.entity = $entity AND r.type = 'ban' AND r.rum <> ''"],
    ];
}

/**
 * Load the engine of the features, missing with a Saturne older than the Modules page
 *
 * @return void
 */
function reedcrm_load_feature_engine(): void
{
    if (!function_exists('saturne_feature_enabled') && file_exists(dol_buildpath('/saturne/lib/feature.lib.php'))) {
        dol_include_once('/saturne/lib/feature.lib.php');
    }
}

/**
 * Tell whether a feature is on. All of them are with a Saturne older than the Modules page
 *
 * @param  string $key Feature
 * @return bool
 */
function reedcrm_feature_enabled(string $key): bool
{
    reedcrm_load_feature_engine();

    return !function_exists('saturne_feature_enabled') || saturne_feature_enabled('reedcrm', $key);
}

/**
 * Tell whether a link to a page of ReedCRM is shown: the features the page belongs to are on
 *
 * @param  string $url URL
 * @return bool
 */
function reedcrm_feature_url_visible(string $url): bool
{
    reedcrm_load_feature_engine();

    return !function_exists('saturne_feature_url_visible') || saturne_feature_url_visible($url, 'reedcrm');
}

/**
 * What a scheduled job of a feature answers instead of running while the feature is off
 *
 * @param  string $key Feature
 * @return string      Output of the job, empty when the feature is on
 */
function reedcrm_feature_job_skipped(string $key): string
{
    reedcrm_load_feature_engine();

    return function_exists('saturne_feature_job_skipped') ? saturne_feature_job_skipped('reedcrm', $key) : '';
}
