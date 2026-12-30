<?php
/*
 * SOCLY Project Header
 *
 *   ███████╗  ██████╗  ██████╗ ██╗     ██╗   ██╗
 *   ██╔════╝ ██╔═══██╗██╔════╝ ██║     ╚██╗ ██╔╝
 *   ███████╗ ██║   ██║██║      ██║      ╚████╔╝
 *   ╚════██║ ██║   ██║██║      ██║       ╚██╔╝
 *   ███████║ ╚██████╔╝╚██████╗ ███████╗   ██║
 *   ╚══════╝  ╚═════╝  ╚═════╝ ╚══════╝   ╚═╝
 *
 *   SOCLY — https://socly.it/
 *   Open-source project for association management.
 *   Independent project by Stimpfl Daniel. Free software.
 *   Repository: https://github.com/dadaloop82/socly_public
 *   License: Socly Source-Available License (Community / Base Edition)
 *   Copyright (c) 2026 Socly. All rights reserved.
 *
 *   This header is part of the project identity. Keep it in derived files.
 *
 */


declare(strict_types=1);

namespace Socly\Support;

/**
 * Builder shared by every printable / PDF document.
 *
 * Before a sheet is generated the operator chooses the language of the document and which
 * sections (and charts) it must contain: the view calls {@see gate()} at the top, renders the
 * whole document when the builder has been confirmed (`?pdf_build=1`) and skips the blocks whose
 * key is not selected through {@see enabled()}. Without any builder parameter everything stays
 * enabled, so bookmarked links and internal callers keep printing the full document.
 */
final class PdfBuilder
{
    /** Languages a document can be generated in (same set as the application locales). */
    public const LANGUAGES = ['it' => 'Italiano', 'de' => 'Deutsch', 'en' => 'English'];

    /** @var array<string,list<string>>|null Sections chosen per document (null = builder not used). */
    private static ?array $selection = null;

    /**
     * Extra checkbox groups of a document (columns of a table, which lines to print…), keyed by
     * document and group: `pdf_<group>[]` in the query string, the chosen values only.
     *
     * @var array<string,array<string,list<string>>>|null
     */
    private static ?array $options = null;

    /**
     * Every printable document with its sections. `group` splits plain sections from charts.
     *
     * @return array<string,array{title:string,sections:list<array{key:string,label:string,group:string}>}>
     */
    public static function documents(): array
    {
        $row = static fn (string $key, string $label, string $group = 'sections'): array => [
            'key' => $key,
            'label' => $label,
            'group' => $group,
        ];

        return [
            'budget_rendiconto' => [
                'title' => __('pdfbuilder.doc_budget_rendiconto'),
                'sections' => [
                    $row('plan', __('pdfbuilder.sec_plan')),
                    $row('unallocated', __('pdfbuilder.sec_unallocated')),
                    $row('totals', __('pdfbuilder.sec_totals')),
                    $row('evidence', __('pdfbuilder.sec_evidence')),
                    $row('withholding', __('pdfbuilder.sec_withholding')),
                    $row('signatures', __('pdfbuilder.sec_signatures')),
                    $row('note', __('pdfbuilder.sec_note')),
                ],
            ],
            'budget_annual' => [
                'title' => __('pdfbuilder.doc_budget_annual'),
                'sections' => [
                    $row('kpis', __('pdfbuilder.sec_kpis')),
                    $row('planned_vs_actual', __('pdfbuilder.sec_planned_vs_actual')),
                    $row('categories', __('pdfbuilder.sec_categories')),
                    $row('accounts', __('pdfbuilder.sec_accounts')),
                    $row('withholding', __('pdfbuilder.sec_withholding')),
                    $row('runts', __('pdfbuilder.sec_runts')),
                    $row('history', __('pdfbuilder.sec_history')),
                    $row('signatures', __('pdfbuilder.sec_signatures')),
                    $row('note', __('pdfbuilder.sec_note')),
                    $row('chart_flow', __('pdfbuilder.chart_flow'), 'charts'),
                    $row('chart_categories_expense', __('pdfbuilder.chart_categories_expense'), 'charts'),
                    $row('chart_categories_income', __('pdfbuilder.chart_categories_income'), 'charts'),
                    $row('chart_monthly', __('pdfbuilder.chart_monthly'), 'charts'),
                    $row('chart_planned_vs_actual', __('pdfbuilder.chart_planned_vs_actual'), 'charts'),
                    $row('chart_balance', __('pdfbuilder.chart_balance'), 'charts'),
                    $row('chart_history', __('pdfbuilder.chart_history'), 'charts'),
                    $row('chart_runts', __('pdfbuilder.chart_runts'), 'charts'),
                    $row('chart_accounts', __('pdfbuilder.chart_accounts'), 'charts'),
                ],
            ],
            'org_officers' => [
                'title' => __('pdfbuilder.doc_org_officers'),
                'sections' => [
                    $row('lede', __('pdfbuilder.sec_lede')),
                    $row('organs', __('pdfbuilder.sec_organs')),
                    $row('signature', __('pdfbuilder.sec_signature')),
                    $row('legal', __('pdfbuilder.sec_legal')),
                ],
            ],
            'org_chart' => [
                'title' => __('pdfbuilder.doc_org_chart'),
                'sections' => [
                    $row('lede', __('pdfbuilder.sec_lede')),
                    $row('root', __('pdfbuilder.sec_chart_root')),
                    $row('board', __('pdfbuilder.sec_chart_board')),
                    $row('control', __('pdfbuilder.sec_chart_control')),
                    $row('commissions', __('pdfbuilder.sec_chart_commissions')),
                    $row('signature', __('pdfbuilder.sec_signature')),
                    $row('legal', __('pdfbuilder.sec_legal')),
                ],
            ],
            'members_registry' => [
                'title' => __('pdfbuilder.doc_members_registry'),
                // Optional columns (birth, residence, tax code) and the card QR are added by the
                // view only when the registry actually carries them.
                'sections' => [
                    $row('lede', __('pdfbuilder.sec_lede')),
                    $row('table', __('pdfbuilder.sec_registry_table')),
                    $row('signature', __('pdfbuilder.sec_signature')),
                    $row('legal', __('pdfbuilder.sec_legal')),
                ],
            ],
            'members_enrollment' => [
                'title' => __('pdfbuilder.doc_members_enrollment'),
                'sections' => [
                    $row('intro', __('pdfbuilder.sec_enrollment_intro')),
                    $row('data', __('pdfbuilder.sec_enrollment_data')),
                    $row('statute', __('pdfbuilder.sec_enrollment_statute')),
                    $row('privacy', __('pdfbuilder.sec_enrollment_privacy')),
                    $row('declaration', __('pdfbuilder.sec_enrollment_declaration')),
                    $row('signatures', __('pdfbuilder.sec_signatures')),
                    $row('meta', __('pdfbuilder.sec_enrollment_meta')),
                ],
            ],
            'modello_d' => [
                'title' => __('pdfbuilder.doc_modello_d'),
                'sections' => [
                    $row('expenses', __('pdfbuilder.sec_expenses')),
                    $row('incomes', __('pdfbuilder.sec_incomes')),
                    $row('investments', __('pdfbuilder.sec_investments')),
                    $row('balances', __('pdfbuilder.sec_balances')),
                    $row('notices', __('pdfbuilder.sec_notices')),
                    $row('prospect', __('pdfbuilder.sec_prospect')),
                    $row('figurative', __('pdfbuilder.sec_figurative')),
                    $row('signature', __('pdfbuilder.sec_signature')),
                ],
            ],
        ];
    }

    /**
     * Sections of the minutes PDF (server-generated): the wizard asks for language and sections
     * in its closing step and MinutesService filters the document with {@see selected()}.
     *
     * @return list<array{key:string,label:string,group:string}>
     */
    public static function minutesSections(): array
    {
        return [
            ['key' => 'attendance', 'label' => __('pdfbuilder.sec_minutes_attendance'), 'group' => 'sections'],
            ['key' => 'agenda', 'label' => __('pdfbuilder.sec_minutes_agenda'), 'group' => 'sections'],
            ['key' => 'notes', 'label' => __('pdfbuilder.sec_minutes_notes'), 'group' => 'sections'],
            ['key' => 'closing', 'label' => __('pdfbuilder.sec_minutes_closing'), 'group' => 'sections'],
            ['key' => 'signatures', 'label' => __('pdfbuilder.sec_signatures'), 'group' => 'sections'],
        ];
    }

    /**
     * Gate of a printable view: shows the builder page until the operator confirms it.
     *
     * @param list<array{key:string,label:string,group?:string}> $extra entries known only at render
     *        time (e.g. the individual organs of the officers declaration)
     * @param list<array{key:string,label:string,hint?:string,values:array<string,string>,checked?:list<string>,scroll?:bool}>
     *        $options extra checkbox groups (table columns, which plan lines to print…): every value
     *        is checked by default and, without a builder submission, everything is printed.
     * @return bool true when the builder was rendered and the caller must stop (`return;`)
     */
    public static function gate(string $doc, array $extra = [], array $options = []): bool
    {
        $definition = self::documents()[$doc] ?? null;
        if ($definition === null) {
            return false;
        }
        $sections = $definition['sections'];
        foreach ($extra as $entry) {
            $key = (string) ($entry['key'] ?? '');
            if ($key === '') {
                continue;
            }
            $sections[] = [
                'key' => $key,
                'label' => (string) ($entry['label'] ?? $key),
                'group' => (string) ($entry['group'] ?? 'sections'),
            ];
        }
        $optionGroups = [];
        foreach ($options as $group) {
            $key = (string) ($group['key'] ?? '');
            if ($key === '') {
                continue;
            }
            $values = is_array($group['values'] ?? null) ? $group['values'] : [];
            if ($values === []) {
                continue;
            }
            $optionGroups[] = [
                'key' => $key,
                'label' => (string) ($group['label'] ?? $key),
                'hint' => (string) ($group['hint'] ?? ''),
                'values' => array_map('strval', $values),
                'checked' => is_array($group['checked'] ?? null)
                    ? array_map('strval', $group['checked'])
                    : array_map('strval', array_keys($values)),
                'scroll' => !empty($group['scroll']),
            ];
        }

        if (self::confirmed()) {
            $posted = $_GET['pdf_sections'] ?? [];
            $posted = is_array($posted) ? array_map('strval', $posted) : [];
            self::$selection ??= [];
            self::$selection[$doc] = array_values(array_intersect(array_column($sections, 'key'), $posted));
            foreach ($optionGroups as $group) {
                $chosen = $_GET['pdf_' . $group['key']] ?? [];
                $chosen = is_array($chosen) ? array_map('strval', $chosen) : [];
                self::$options[$doc][$group['key']] = array_values(array_intersect(
                    array_map('strval', array_keys($group['values'])),
                    $chosen
                ));
            }
            return false;
        }

        echo self::page((string) $definition['title'], $sections, $optionGroups);

        return true;
    }

    /**
     * Whether one value of an option group must be printed: everything when the builder was not
     * used (or the group was not offered), otherwise only the values that stayed checked.
     */
    public static function optionEnabled(string $doc, string $key, string $value): bool
    {
        $chosen = self::$options[$doc][$key] ?? null;
        if ($chosen === null) {
            return true;
        }
        return in_array((string) $value, $chosen, true);
    }

    /** True when the builder form was submitted (the page must render the document). */
    public static function confirmed(): bool
    {
        return (string) ($_GET['pdf_build'] ?? '') === '1';
    }

    /** Language the page (and therefore the document) is being rendered in. */
    public static function locale(): string
    {
        try {
            $locale = (string) app('translator')->getLocale();
            if (isset(self::LANGUAGES[$locale])) {
                return $locale;
            }
        } catch (\Throwable) {
        }
        return app_locale();
    }

    /**
     * Whether a section of the document must be printed. Without a builder submission every
     * section is enabled (previous behaviour, links and callers untouched).
     */
    public static function enabled(string $doc, string $section): bool
    {
        if (self::$selection === null || !array_key_exists($doc, self::$selection)) {
            return true;
        }
        return in_array($section, self::$selection[$doc], true);
    }

    /**
     * Sections chosen for a server-generated document (the minutes): everything when absent.
     *
     * @param list<string>|null $chosen
     * @return list<string>
     */
    public static function selected(?array $chosen): array
    {
        if ($chosen === null) {
            return array_column(self::minutesSections(), 'key');
        }
        return array_values(array_intersect(array_column(self::minutesSections(), 'key'), $chosen));
    }

    /**
     * Standalone builder page: same document URL, submitted with `pdf_build=1` plus the chosen
     * `pdf_lang`, `pdf_sections[]` and the extra `pdf_<group>[]` checkbox groups. The document
     * language travels as `pdf_lang` so it is never confused with the interface switch (`lang`).
     *
     * @param list<array{key:string,label:string,group:string}> $sections
     * @param list<array{key:string,label:string,hint:string,values:array<string,string>,checked:list<string>,scroll:bool}> $optionGroups
     */
    private static function page(string $title, array $sections, array $optionGroups = []): string
    {
        $uri = (string) ($_SERVER['REQUEST_URI'] ?? '');
        $path = (string) (parse_url($uri, PHP_URL_PATH) ?: '');
        parse_str((string) (parse_url($uri, PHP_URL_QUERY) ?: ''), $params);
        // Every `pdf_*` parameter belongs to a previous builder submission: the form rebuilds them.
        foreach (array_keys($params) as $name) {
            $name = (string) $name;
            if (str_starts_with($name, 'pdf_') || in_array($name, ['lang', 'locale'], true)) {
                unset($params[$name]);
            }
        }
        $locale = self::locale();
        $groups = ['sections' => [], 'charts' => []];
        foreach ($sections as $row) {
            $groups[$row['group']][$row['key']] = $row['label'];
        }
        $jsVersion = (string) (@filemtime(base_path('public/assets/js/pdf-builder.js')) ?: time());
        ob_start();
        ?>
<!DOCTYPE html>
<html lang="<?= e($locale) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($title) ?> — <?= e(__('pdfbuilder.title')) ?></title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; padding: 24px 16px 40px; font: 14px/1.45 "Segoe UI", Helvetica, Arial, sans-serif; color: #16181d; background: #f4f1ef; }
        .pdf-builder { max-width: 720px; margin: 0 auto; background: #fff; border: 1px solid #d8d5d2; border-radius: 16px; padding: 1.3rem 1.4rem 1.5rem; }
        .pdf-builder h1 { font-size: 1.25rem; margin: 0.2rem 0 0.4rem; }
        .pdf-builder .kicker { margin: 0; font-size: 0.72rem; font-weight: 700; letter-spacing: 0.08em; text-transform: uppercase; color: #0D6E66; }
        .pdf-builder .lede { margin: 0 0 1.1rem; color: #555; }
        .pdf-builder fieldset { border: 1px solid #e3e0dd; border-radius: 12px; padding: 0.7rem 0.9rem 0.8rem; margin: 0 0 0.9rem; }
        .pdf-builder legend { padding: 0 0.35rem; font-size: 0.78rem; font-weight: 700; letter-spacing: 0.05em; text-transform: uppercase; color: #555; }
        .pb-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(220px, 1fr)); gap: 0.35rem 0.9rem; }
        .pb-option { display: flex; align-items: flex-start; gap: 0.45rem; padding: 0.2rem 0; cursor: pointer; }
        .pb-option input { margin-top: 0.2rem; }
        .pb-actions { display: flex; flex-wrap: wrap; gap: 0.5rem; align-items: center; justify-content: flex-end; margin-top: 1rem; }
        .pb-actions button { font: inherit; font-weight: 600; border-radius: 10px; border: 1px solid #c9c4c0; background: #fff; color: #16181d; padding: 0.45rem 0.9rem; cursor: pointer; }
        .pb-actions .pb-primary { background: #0D6E66; border-color: #0D6E66; color: #fff; }
        .pb-hint { margin: 0.8rem 0 0; font-size: 0.8rem; color: #666; }
        .pb-group-hint { margin: -0.15rem 0 0.55rem; font-size: 0.8rem; color: #666; }
        .pb-group-tools { display: flex; gap: 0.4rem; margin: 0 0 0.5rem; }
        .pb-group-tools button { font: inherit; font-size: 0.78rem; font-weight: 600; border-radius: 8px; border: 1px solid #c9c4c0; background: #fff; color: #16181d; padding: 0.2rem 0.6rem; cursor: pointer; }
        /* Long lists (the plan lines of a whole year) scroll inside their box. */
        .pb-scroll { max-height: 15rem; overflow-y: auto; padding-right: 0.35rem; }
    </style>
    <script src="<?= e(asset('js/pdf-builder.js')) ?>?v=<?= e($jsVersion) ?>" defer></script>
</head>
<body>
<main class="pdf-builder">
    <p class="kicker"><?= e(__('pdfbuilder.title')) ?></p>
    <h1><?= e($title) ?></h1>
    <p class="lede"><?= e(__('pdfbuilder.lede')) ?></p>
    <form method="get" action="<?= e($path !== '' ? $path : '/') ?>" data-pdf-builder>
        <input type="hidden" name="pdf_build" value="1">
        <?php foreach ($params as $name => $value): ?>
            <?php if (is_scalar($value)): ?>
                <input type="hidden" name="<?= e((string) $name) ?>" value="<?= e((string) $value) ?>">
            <?php endif; ?>
        <?php endforeach; ?>
        <fieldset>
            <legend><?= e(__('pdfbuilder.language')) ?></legend>
            <div class="pb-grid">
                <?php foreach (self::LANGUAGES as $code => $label): ?>
                    <label class="pb-option">
                        <input type="radio" name="pdf_lang" value="<?= e($code) ?>" <?= $code === $locale ? 'checked' : '' ?>>
                        <span><?= e($label) ?></span>
                    </label>
                <?php endforeach; ?>
            </div>
        </fieldset>
        <?php foreach ($groups as $group => $entries): ?>
            <?php if ($entries === []) { continue; } ?>
            <fieldset>
                <legend><?= e($group === 'charts' ? __('pdfbuilder.charts') : __('pdfbuilder.sections')) ?></legend>
                <div class="pb-grid">
                    <?php foreach ($entries as $key => $label): ?>
                        <label class="pb-option">
                            <input type="checkbox" name="pdf_sections[]" value="<?= e((string) $key) ?>" checked>
                            <span><?= e((string) $label) ?></span>
                        </label>
                    <?php endforeach; ?>
                </div>
            </fieldset>
        <?php endforeach; ?>
        <?php foreach ($optionGroups as $optionGroup): ?>
            <fieldset data-pdf-option-group>
                <legend><?= e($optionGroup['label']) ?></legend>
                <?php if ($optionGroup['hint'] !== ''): ?>
                    <p class="pb-group-hint"><?= e($optionGroup['hint']) ?></p>
                <?php endif; ?>
                <div class="pb-group-tools">
                    <button type="button" data-pdf-option-all><?= e(__('pdfbuilder.select_all')) ?></button>
                    <button type="button" data-pdf-option-none><?= e(__('pdfbuilder.select_none')) ?></button>
                </div>
                <div class="pb-grid<?= $optionGroup['scroll'] ? ' pb-scroll' : '' ?>">
                    <?php foreach ($optionGroup['values'] as $value => $label): ?>
                        <label class="pb-option">
                            <input type="checkbox" name="pdf_<?= e($optionGroup['key']) ?>[]"
                                   value="<?= e((string) $value) ?>" data-pdf-option
                                   <?= in_array((string) $value, $optionGroup['checked'], true) ? 'checked' : '' ?>>
                            <span><?= e((string) $label) ?></span>
                        </label>
                    <?php endforeach; ?>
                </div>
            </fieldset>
        <?php endforeach; ?>
        <div class="pb-actions">
            <button type="button" data-pdf-select-all><?= e(__('pdfbuilder.select_all')) ?></button>
            <button type="button" data-pdf-select-none><?= e(__('pdfbuilder.select_none')) ?></button>
            <button type="button" data-pdf-builder-back><?= e(__('common.cancel')) ?></button>
            <button type="submit" class="pb-primary"><?= e(__('pdfbuilder.generate')) ?></button>
        </div>
    </form>
    <p class="pb-hint"><?= e(__('pdfbuilder.hint')) ?></p>
</main>
</body>
</html>
        <?php
        return (string) ob_get_clean();
    }
}

