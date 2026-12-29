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

namespace Socly\Services;

use Socly\Core\Database;

/**
 * Cash flow statement - Form D of the Ministerial Decree of 18 April 2020 (RUNTS).
 * The ministerial model is in Italian by law: the official labels of the items remain in Italian,
 * while the interface (titles, buttons, notes) is translated.
 * The amounts come from the approved cash book movements of the year: each movement is classified
 * in its own item (`treasury_movements.runts_line`); missing items stay unclassified, while legacy
 * rows with an invalid item fall back to the treasury category.
 */
final class RuntsReportService
{
    /**
     * Legal threshold: the cash flow statement is drawn up below this revenue figure (Form D).
     */
    public const CASH_LIMIT = 220000.0;

    /**
     * Technical item: internal movements (account transfers, deposits/withdrawals) outside tables
     * A–E.
     */
    public const INTERNAL_LINE = 'X1';

    /**
     * Official structure of Model D: sections A–E with exit and entry entries.
     *
     * @var array<string,array{label:string,expense:array<string,string>,income:array<string,string>}>
     */
    private const SECTIONS = [
        'A' => [
            'label' => 'A) Attività di interesse generale',
            'expense' => [
                'A-E1' => '1) Materie prime, sussidiarie, di consumo e di merci',
                'A-E2' => '2) Servizi',
                'A-E3' => '3) Godimento di beni di terzi',
                'A-E4' => '4) Personale',
                'A-E5' => '5) Uscite diverse di gestione',
            ],
            'income' => [
                'A-I1' => '1) Entrate da quote associative e apporti dei fondatori',
                'A-I2' => '2) Entrate dagli associati per attività mutualistiche',
                'A-I3' => '3) Entrate per prestazioni e cessioni ad associati e fondatori',
                'A-I4' => '4) Erogazioni liberali',
                'A-I5' => '5) Entrate del 5 per mille',
                'A-I6' => '6) Contributi da soggetti privati',
                'A-I7' => '7) Entrate per prestazioni e cessioni a terzi',
                'A-I8' => '8) Contributi da enti pubblici',
                'A-I9' => '9) Entrate da contratti con enti pubblici',
                'A-I10' => '10) Altre entrate',
            ],
        ],
        'B' => [
            'label' => 'B) Attività diverse',
            'expense' => [
                'B-E1' => '1) Acquisto materie prime, sussidiarie, di consumo e merci',
                'B-E2' => '2) Servizi',
                'B-E3' => '3) Godimento beni di terzi',
                'B-E4' => '4) Personale',
                'B-E5' => '5) Uscite diverse di gestione',
            ],
            'income' => [
                'B-I1' => '1) Entrate per prestazioni e cessioni ad associati e fondatori',
                'B-I2' => '2) Contributi da soggetti privati',
                'B-I3' => '3) Entrate per prestazioni e cessioni a terzi',
                'B-I4' => '4) Contributi da enti pubblici',
                'B-I5' => '5) Entrate da contratti con enti pubblici',
                'B-I6' => '6) Altre entrate',
            ],
        ],
        'C' => [
            'label' => 'C) Attività di raccolta fondi',
            'expense' => [
                'C-E1' => '1) Uscite per raccolte fondi abituali',
                'C-E2' => '2) Uscite per raccolte fondi occasionali',
                'C-E3' => '3) Altre uscite',
            ],
            'income' => [
                'C-I1' => '1) Entrate da raccolte fondi abituali',
                'C-I2' => '2) Entrate da raccolte fondi occasionali',
                'C-I3' => '3) Altre entrate',
            ],
        ],
        'D' => [
            'label' => 'D) Attività finanziarie e patrimoniali',
            'expense' => [
                'D-E1' => '1) Su rapporti bancari',
                'D-E2' => '2) Su investimenti finanziari',
                'D-E3' => '3) Su patrimonio edilizio',
                'D-E4' => '4) Su altri beni patrimoniali',
                'D-E5' => '5) Altre uscite',
            ],
            'income' => [
                'D-I1' => '1) Da rapporti bancari',
                'D-I2' => '2) Da altri investimenti finanziari',
                'D-I3' => '3) Da patrimonio edilizio',
                'D-I4' => '4) Da altri beni patrimoniali',
                'D-I5' => '5) Altre entrate',
            ],
        ],
        'E' => [
            'label' => 'E) Supporto generale',
            'expense' => [
                'E-E1' => '1) Materie prime, sussidiarie, di consumo e di merci',
                'E-E2' => '2) Servizi',
                'E-E3' => '3) Godimento di beni di terzi',
                'E-E4' => '4) Personale',
                'E-E5' => '5) Altre uscite',
            ],
            'income' => [
                'E-I1' => '1) Entrate da distacco del personale',
                'E-I2' => '2) Altre entrate di supporto generale',
            ],
        ],
    ];

    /**
     * Investment and financing section of Model D (rows 79–82): it sits outside the operating
     * totals of sections A–E, exactly like the official workbook.
     *
     * @var array{label:string,expense:array<string,string>,income:array<string,string>}
     */
    private const INVESTMENTS = [
        'label' => 'Investimenti e finanziamenti',
        'expense' => [
            'INV-E1' => '1) Investimenti in immobilizzazioni inerenti alle attività di interesse generale',
            'INV-E2' => '2) Investimenti in immobilizzazioni inerenti alle attività diverse',
            'INV-E3' => '3) Investimenti in attività finanziarie e patrimoniali',
            'INV-E4' => '4) Rimborso di finanziamenti per quota capitale e di prestiti',
        ],
        'income' => [
            'INV-I1' => '1) Disinvestimenti in immobilizzazioni inerenti alle attività di interesse generale',
            'INV-I2' => '2) Disinvestimenti in immobilizzazioni inerenti alle attività diverse',
            'INV-I3' => '3) Disinvestimenti in attività finanziarie e patrimoniali',
            'INV-I4' => '4) Ricevimento di finanziamenti e di prestiti',
        ],
    ];

    /**
     * Treasury category ⇒ item of Model D. Explicit direction because the same category can be used
     * for incoming and outgoing.
     *
     * @var array<string,array{expense?:string,income?:string}>
     */
    private const CATEGORY_MAP = [
        'membership_fee' => ['income' => 'A-I1'],
        'public_grants' => ['income' => 'A-I8'],
        'donation' => ['income' => 'A-I4'],
        'five_per_thousand' => ['income' => 'A-I5'],
        'institutional_activities' => ['income' => 'A-I7', 'expense' => 'A-E2'],
        // Sections B (attività diverse) and C (raccolte fondi) are only for a real commercial
        // activity or a declared fundraising campaign: a sponsorship, a ticket or an event of an
        // association that works for the public interest is still section A.
        'sponsorship' => ['income' => 'A-I4'],
        'commercial_sales' => ['income' => 'A-I7', 'expense' => 'B-E5'],
        'events' => ['income' => 'A-I7', 'expense' => 'A-E2'],
        'financial_income' => ['income' => 'D-I1'],
        'rent' => ['expense' => 'A-E3'],
        'utilities' => ['expense' => 'A-E2'],
        'supplies' => ['expense' => 'A-E1'],
        'event_costs' => ['expense' => 'A-E2'],
        'volunteer_reimbursement' => ['expense' => 'A-E5', 'income' => 'A-I10'],
        // “Compensi, collaborazioni e personale”: fees and collaborations are services, a real
        // payroll is recognised by its words (busta paga, stipendi, contributi INPS) or chosen.
        'personnel' => ['expense' => 'A-E2'],
        'services_consulting' => ['expense' => 'A-E2'],
        // A premium refund is “altre entrate”, never a charge of the financial section.
        'insurance' => ['expense' => 'A-E2', 'income' => 'A-I10'],
        'maintenance' => ['expense' => 'A-E2'],
        // Consumption default: durable goods (immobilizzazioni) are recognised by the words of the
        // movement, see KEYWORD_RULES, or chosen by hand.
        'equipment' => ['expense' => 'A-E1'],
        'marketing_promo' => ['expense' => 'A-E2'],
        'taxes' => ['expense' => 'E-E5', 'income' => 'A-I10'],
        'bank_fees' => ['expense' => 'D-E1'],
        // “Rapporti finanziari con i soci”: the money received and the money given are financings and
        // loans (rows 79–82), their settlements close them, the interest stays among the financial
        // income and charges of section D.
        'member_financing_received' => ['income' => 'INV-I4'],
        'member_financing_refund' => ['expense' => 'INV-E4'],
        'member_financing_early_settlement' => ['expense' => 'INV-E4'],
        'member_loan_granted' => ['expense' => 'INV-E3'],
        'member_loan_repayment' => ['income' => 'INV-I3'],
        'member_loan_installment' => ['income' => 'INV-I3'],
        'member_loan_early_settlement' => ['income' => 'INV-I3'],
        'member_loan_offset' => ['income' => 'INV-I3', 'expense' => 'INV-E4'],
        'member_loan_reversal' => ['income' => 'INV-I4', 'expense' => 'INV-E4'],
        'member_loan_interest_income' => ['income' => 'D-I2'],
        'member_loan_interest_expense' => ['expense' => 'D-E2'],
        'security_deposit' => ['expense' => 'INV-E3', 'income' => 'INV-I3'],
        'internal_transfer' => ['expense' => self::INTERNAL_LINE, 'income' => self::INTERNAL_LINE],
        'cash_deposit_withdrawal' => ['expense' => self::INTERNAL_LINE, 'income' => self::INTERNAL_LINE],
    ];

    /**
     * Words of the movement (description, counterparty, notes) that identify a Model D item. Each
     * entry is [pattern, item, strong]: a strong rule overrides the treasury category (a delegated
     * F24 is a tax, a SIAE invoice is a service, “busta paga” is payroll, a projector is an
     * investment); a weak rule only helps when the category has no mapping of its own (custom
     * categories, “Altro”). First matching rule wins, so specific rules come before generic ones.
     * They feed the automatic item of a movement whose Model D line was left on “automatic”; the
     * operator can always overwrite the result.
     *
     * @var array<string,list<array{0:string,1:string,2?:bool}>> direction ⇒ list of [pattern, item, strong]
     */
    private const KEYWORD_RULES = [
        'expense' => [
            // Refunds of financings and loans (before the generic “prestito” rules).
            ['~\b(rimborso|restituzione|estinzione)\b.*\b(prestito|finanziament|anticipo)~', 'INV-E4', true],
            ['~\b(concessione|erogazione)\b.*\bprestito\b~', 'INV-E3', true],
            // Payroll of employees (before the generic fees).
            ['~\b(busta paga|stipend\w*|retribuzion\w*|contributi (inps|previdenziali)|cedolin\w*)~', 'A-E4', true],
            // Tributes, F24 and taxes.
            ['~\bf24\b|\b(agenzia (delle )?entrate|erario|ravvedimento|irap|ires)~', 'E-E5', true],
            // Stamp duty and bank charges.
            ['~\b(imposta di bollo|bollo (conto|e/c)|commission[ei] (bancar|pos|e spese)|spese bancar\w*|costo bonifico|canone (mensile )?del conto)~', 'D-E1', true],
            // Rent of the premises.
            ['~\b(affitt\w*|locazione|fitto|pigione)~', 'A-E3', true],
            // Projection rights, SIAE, music licences.
            ['~\b(siae|diritti (di )?(proiezion\w*|film|d.autore)|licenz[ae] musical\w*|mplc)~', 'A-E2', true],
            // Durable goods: investments (immobilizzazioni).
            ['~\b(proiettore|proiettori|videoproiettore|impianto|attrezzatur\w*|arredo|notebook|computer|server|stampante|schermo|strumenti musicali|immobilizzazion\w*)~', 'INV-E1', true],
            // Fees, services and hospitality: collaborators, artists, professionals.
            ['~\b(compens\w*|prestazion\w*|collaborazion\w*|consulenz\w*|onorari\w*|hotel|albergo|ospitalit\w*)~', 'A-E2', true],
            // Insurances and policies.
            ['~\b(assicurazion\w*|polizza)\b~', 'A-E2'],
            // Utilities, software and subscriptions.
            ['~\b(enel|edison|seab|wind ?tre|vodafone|iliad|aruba|utenz\w*|energia elettrica|telefon\w*|internet|hosting|dominio|software|abbonament\w*|zoom|google workspace|microsoft 365|facebook|whatsapp|wix|netflix|vimeo|webador|itunes)~', 'A-E2'],
            // Reimbursement to volunteers.
            ['~\brimbors[oi] (spese|volontari|soci)~', 'A-E5'],
            // Promotion and printing.
            ['~\b(promozion\w*|stampa|poster|locandin\w*|volantin\w*|pubblicit\w*|tipografia)~', 'A-E2'],
            // Stationery, consumables and refreshments.
            ['~\b(cancelleri\w*|materiale di consumo|materie prime|sussidiari\w*|alimentari|rinfresco|bibite|bevande|snack)~', 'A-E1'],
            // Taxes, penalties and collection files of custom categories.
            ['~\b(tribut\w*|cartella|riscossion\w*|pignorament\w*|sopravvenienz\w*|sanzion\w*)\b~', 'E-E5'],
        ],
        'income' => [
            // 5 per mille.
            ['~(5 ?x ?1000|cinque per mille|5 per mille)~', 'A-I5', true],
            // Internal transfers and petty cash.
            ['~\b(fondo cassa|giroconto|trasferimento (interno|tra conti)|versamento (in banca|contanti))~', 'X1', true],
            // Repayment of a loan the association gave (before the loans received).
            ['~\b(rimborso|restituzione)\b.*\b(prestito|finanziament)~', 'INV-I3', true],
            // Loans and financings received.
            ['~\b(prestito|mutuo|anticipo fatt\w*|finanziamento (ricevuto|socio|infruttifero)|fido)~', 'INV-I4', true],
            // Interest and financial income.
            ['~\b(interessi (attivi|bancari|creditori)|proventi finanziari)~', 'D-I1', true],
            // Membership fees, cards, enrolments.
            ['~\b(quota (associativa|sociale|di iscrizione|d.iscrizione)|tesseramento|tessera (socio|associativa)|socio (onorario|sostenitore)|iscrizione (socio|annuale|all.associazione))~', 'A-I1', true],
            // Public grants: a contribution coming from a public body.
            ['~\b(contribut\w*|finanziament\w*|sovvenzion\w*|band[oi])\b.*\b(provincia|comune|regione|municipio|ente pubblico|pubblic\w*|stato|europa|comunit\w*|fondazione)~', 'A-I8', true],
            // Donations and sponsorships of the institutional activity.
            ['~\b(donazion\w*|erogazion[ei] liberal\w*|sponsorizzazion\w*|offerta libera|beneficenza)~', 'A-I4'],
            // Refunds, chargebacks and roundings: never a membership fee.
            ['~\b(rimborso (spese|premio|assicurativ\w*|spese bancarie)|storno|arrotondament\w*|riaccredit\w*)~', 'A-I10'],
            // Tickets, passes, presales, sales and services to third parties.
            ['~\b(bigliett\w*|abbonament\w*|ingress[oi]|prevendit\w*|ticket|cassett\w*|incass[oi]|vendita|dvd|spettacol\w*|corso|workshop|laboratori|proiezion\w*)~', 'A-I7'],
        ],
    ];

    public function __construct(private readonly Database $db)
    {
    }

    /**
     * Model D entry label (for summary of changes).
     */
    public static function lineLabel(string $line): string
    {
        $line = strtoupper(trim($line));
        if ($line === '') {
            return '';
        }
        foreach (self::SECTIONS as $section) {
            foreach (['expense', 'income'] as $direction) {
                foreach ($section[$direction] as $key => $label) {
                    if ($key === $line) {
                        return $label;
                    }
                }
            }
        }
        foreach (['expense', 'income'] as $direction) {
            foreach (self::INVESTMENTS[$direction] as $key => $label) {
                if ($key === $line) {
                    return $label;
                }
            }
        }

        return $line;
    }

    /**
     * Model D entry label prefixed with its section: the same wording appears in several sections
     * (“1) Servizi” in A, B and E), so the bare label is ambiguous in the import menus.
     */
    public static function lineLabelWithSection(string $line): string
    {
        $line = strtoupper(trim($line));
        if ($line === '') {
            return '';
        }
        foreach (self::SECTIONS as $letter => $section) {
            foreach (['expense', 'income'] as $direction) {
                if (isset($section[$direction][$line])) {
                    return self::sectionLabel((string) $letter) . ' — ' . $section[$direction][$line];
                }
            }
        }
        foreach (['expense', 'income'] as $direction) {
            if (isset(self::INVESTMENTS[$direction][$line])) {
                return self::sectionLabel('INV') . ' — ' . self::INVESTMENTS[$direction][$line];
            }
        }

        return $line;
    }

    /**
     * Model D entries (expenses first, then income) with the section inside the label, ready for the
     * selects that are not grouped by section.
     *
     * @return list<array{value:string,label:string}>
     */
    public static function lineOptions(): array
    {
        $out = [];
        foreach (['expense', 'income'] as $direction) {
            foreach (self::SECTIONS as $letter => $section) {
                foreach ($section[$direction] as $key => $label) {
                    if (isset($out[$key])) {
                        continue;
                    }
                    $out[$key] = [
                        'value' => (string) $key,
                        'label' => self::sectionLabel((string) $letter) . ' — ' . $label,
                    ];
                }
            }
            foreach (self::INVESTMENTS[$direction] as $key => $label) {
                if (isset($out[$key])) {
                    continue;
                }
                $out[$key] = [
                    'value' => (string) $key,
                    'label' => self::sectionLabel('INV') . ' — ' . $label,
                ];
            }
        }

        return array_values($out);
    }

    /**
     * Section label (A–E and the investment block); the official text of Model D remains the fallback.
     */
    public static function sectionLabel(string $letter): string
    {
        $letter = strtoupper($letter);
        if ($letter === 'INV') {
            $key = 'runts.section_investments';
            $translated = (string) __($key);
            return $translated !== $key && $translated !== '' ? $translated : self::INVESTMENTS['label'];
        }
        $fallback = (string) (self::SECTIONS[$letter]['label'] ?? '');
        $key = 'runts.section_' . strtolower($letter);
        $translated = (string) __($key);
        return $translated !== $key && $translated !== '' ? $translated : $fallback;
    }

    /**
     * Items of Model D grouped by section, for the selects of the movements form.
     *
     * @return list<array{key:string,label:string,options:list<array{value:string,label:string}>}>
     */
    public static function selectGroups(string $direction): array
    {
        $direction = $direction === 'income' ? 'income' : 'expense';
        $groups = [];
        foreach (self::SECTIONS as $letter => $section) {
            $options = [];
            foreach ($section[$direction] as $key => $label) {
                $options[] = ['value' => $key, 'label' => $label];
            }
            if ($options !== []) {
                $groups[] = [
                    'key' => (string) $letter,
                    'label' => self::sectionLabel((string) $letter),
                    'options' => $options,
                ];
            }
        }
        $investmentOptions = [];
        foreach (self::INVESTMENTS[$direction] as $key => $label) {
            $investmentOptions[] = ['value' => $key, 'label' => $label];
        }
        if ($investmentOptions !== []) {
            $groups[] = [
                'key' => 'INV',
                'label' => self::sectionLabel('INV'),
                'options' => $investmentOptions,
            ];
        }
        return $groups;
    }

    /**
     * Voice chosen explicitly, otherwise the one suggested by the category.
     */
    public static function normalizeLine(string $line, string $category, string $direction): string
    {
        $line = strtoupper(trim($line));
        if ($line === '' || !self::isKnownLine($line, $direction)) {
            return self::lineForCategory($category, $direction);
        }
        return $line;
    }

    /**
     * Model D item suggested by the treasury category.
     */
    public static function lineForCategory(string $category, string $direction): string
    {
        $direction = $direction === 'income' ? 'income' : 'expense';
        $category = strtolower(trim($category));
        $mapped = self::CATEGORY_MAP[$category][$direction] ?? '';
        if ($mapped !== '') {
            return $mapped;
        }
        // Custom categories: they end up among the "others" of section A and remain editable.
        return $direction === 'income' ? 'A-I10' : 'A-E5';
    }

    /**
     * Model D item recognised from the words of the movement (description and counterparty — the
     * notes are an internal memo and may quote anything, so they are not read): empty when no rule
     * matches. With `$strongOnly` only the rules that override the category are tried. The text is
     * lower-cased and stripped of the accents, so the same rule covers “Assicurazione” and
     * “ASSICURAZIONE”, “perché” and “perche”.
     */
    public static function keywordLine(
        string $direction,
        string $description = '',
        string $beneficiary = '',
        bool $strongOnly = false
    ): string {
        $direction = $direction === 'income' ? 'income' : 'expense';
        $text = self::ruleText($description . ' ' . $beneficiary);
        if ($text === '') {
            return '';
        }
        foreach (self::KEYWORD_RULES[$direction] ?? [] as $rule) {
            if ($strongOnly && empty($rule[2])) {
                continue;
            }
            if (preg_match((string) $rule[0], $text) === 1) {
                return (string) $rule[1];
            }
        }
        return '';
    }

    /**
     * Model D item recognised from what was entered: a strong rule of the text wins, otherwise the
     * category map, and when the category has no mapping of its own (custom categories, “Altro”)
     * the remaining rules of the text suggest the item. This is what the “automatic” item of a
     * movement means: the operator only chooses the item when the suggestion is wrong.
     */
    public static function suggestLine(
        string $direction,
        string $category,
        string $description = '',
        string $beneficiary = ''
    ): string {
        $strong = self::keywordLine($direction, $description, $beneficiary, true);
        if ($strong !== '') {
            return $strong;
        }
        $mapped = self::lineForCategory($category, $direction);
        if (!self::isFallbackLine($mapped, $direction === 'income' ? 'income' : 'expense')) {
            return $mapped;
        }
        $keyword = self::keywordLine($direction, $description, $beneficiary);

        return $keyword !== '' ? $keyword : $mapped;
    }

    /**
     * Text prepared for the keyword rules: lower case, accents folded, blanks collapsed.
     */
    private static function ruleText(string $text): string
    {
        $text = mb_strtolower(trim($text));
        if ($text === '') {
            return '';
        }
        $text = strtr($text, [
            'à' => 'a', 'á' => 'a', 'â' => 'a', 'ä' => 'a',
            'è' => 'e', 'é' => 'e', 'ê' => 'e', 'ë' => 'e',
            'ì' => 'i', 'í' => 'i', 'î' => 'i', 'ï' => 'i',
            'ò' => 'o', 'ó' => 'o', 'ô' => 'o', 'ö' => 'o',
            'ù' => 'u', 'ú' => 'u', 'û' => 'u', 'ü' => 'u',
            'ç' => 'c', 'ñ' => 'n',
        ]);
        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }

    /**
     * True when the voice belongs to the indicated direction (or is the internal technical one).
     */
    public static function isKnownLine(string $line, string $direction): bool
    {
        if ($line === self::INTERNAL_LINE) {
            return true;
        }
        foreach (self::SECTIONS as $section) {
            if (isset($section[$direction][$line])) {
                return true;
            }
        }
        return isset(self::INVESTMENTS[$direction][$line]);
    }

    /**
     * Directions in which a Model D item is valid (empty for the internal technical item).
     *
     * @return list<string>
     */
    public static function lineDirections(string $line): array
    {
        $line = strtoupper(trim($line));
        if ($line === '' || $line === self::INTERNAL_LINE) {
            return [];
        }
        $out = [];
        foreach (['expense', 'income'] as $direction) {
            if (self::isKnownLine($line, $direction)) {
                $out[] = $direction;
            }
        }
        return $out;
    }

    /**
     * All official items valid for a direction, plus the internal technical item. The ledger uses
     * this list to decide when an explicit `runts_line` is invalid and the category fallback applies.
     *
     * @return list<string>
     */
    public static function knownLines(string $direction): array
    {
        $direction = $direction === 'income' ? 'income' : 'expense';
        $out = [self::INTERNAL_LINE];
        foreach (self::SECTIONS as $section) {
            foreach (array_keys($section[$direction]) as $key) {
                $out[] = (string) $key;
            }
        }
        foreach (array_keys(self::INVESTMENTS[$direction]) as $key) {
            $out[] = (string) $key;
        }
        return array_values(array_unique($out));
    }

    /**
     * Treasury categories whose automatic classification lands on the given Model D item.
     *
     * @return list<string>
     */
    public static function categoriesForLine(string $line, string $direction): array
    {
        $line = strtoupper(trim($line));
        $direction = $direction === 'income' ? 'income' : 'expense';
        $out = [];
        foreach (self::CATEGORY_MAP as $category => $map) {
            if (($map[$direction] ?? '') === $line) {
                $out[] = (string) $category;
            }
        }
        return $out;
    }

    /**
     * Categories that have an explicit mapping for the direction. Every other category (including
     * custom ones) falls back to A-E5 / A-I10, exactly like `lineForCategory()`.
     *
     * @return list<string>
     */
    public static function categoriesMappedFor(string $direction): array
    {
        $direction = $direction === 'income' ? 'income' : 'expense';
        $out = [];
        foreach (self::CATEGORY_MAP as $category => $map) {
            if (($map[$direction] ?? '') !== '') {
                $out[] = (string) $category;
            }
        }
        return $out;
    }

    /**
     * True when the item also collects every category without an explicit mapping.
     */
    public static function isFallbackLine(string $line, string $direction): bool
    {
        $line = strtoupper(trim($line));
        return ($direction === 'income' && $line === 'A-I10')
            || ($direction === 'expense' && $line === 'A-E5');
    }

    /**
     * Years with approved cash flows.
     *
     * @return list<int>
     */
    public function years(): array
    {
        $rows = $this->db->fetchAll(
            'SELECT DISTINCT YEAR(movement_date) AS y
             FROM treasury_movements
             WHERE approved_at IS NOT NULL AND superseded_at IS NULL
             ORDER BY y DESC'
        );
        $out = [];
        foreach ($rows as $row) {
            $year = (int) ($row['y'] ?? 0);
            if ($year >= 2000) {
                $out[] = $year;
            }
        }
        return $out;
    }

    /**
     * Years present in the cash book, with how many movements are approved (the Model D
     * only uses approved ones). The chooser must show every year the association actually
     * has in Prima cassa, so a year still waiting for approval is visible too.
     *
     * @return list<array{year:int,approved:int,total:int}>
     */
    public function yearsOverview(): array
    {
        $rows = $this->db->fetchAll(
            'SELECT YEAR(movement_date) AS y,
                    SUM(CASE WHEN approved_at IS NOT NULL THEN 1 ELSE 0 END) AS approved,
                    COUNT(*) AS total
             FROM treasury_movements
             WHERE superseded_at IS NULL
             GROUP BY YEAR(movement_date)
             ORDER BY y DESC'
        );
        $out = [];
        foreach ($rows as $row) {
            $year = (int) ($row['y'] ?? 0);
            if ($year < 2000) {
                continue;
            }
            $out[] = [
                'year' => $year,
                'approved' => (int) ($row['approved'] ?? 0),
                'total' => (int) ($row['total'] ?? 0),
            ];
        }
        return $out;
    }

    /**
     * Revenue for the year, internal movements excluded. Same reading as the report: budget amount
     * (gross of the withholding) and no link row of the F24 payments.
     */
    public function totalIncome(int $year): float
    {
        $row = $this->db->fetch(
            "SELECT COALESCE(SUM(" . TreasuryService::BUDGET_AMOUNT_SQL . "), 0) AS total
             FROM treasury_movements
             WHERE approved_at IS NOT NULL AND superseded_at IS NULL
               AND " . TreasuryService::BUDGET_ROW_SQL . "
               AND direction = 'income'
               AND YEAR(movement_date) = :y
               AND (runts_line IS NULL OR UPPER(runts_line) <> 'X1')
               AND category NOT IN ('internal_transfer', 'cash_deposit_withdrawal')",
            ['y' => $year]
        );
        return round((float) ($row['total'] ?? 0), 2);
    }

    /**
     * One year can be drawn up with Form D only below the legal threshold.
     */
    public function canGenerate(int $year): bool
    {
        return $this->totalIncome($year) < self::CASH_LIMIT;
    }

    /**
     * Cash flow statement for the year: sections A–E, totals, cash/bank statement.
     *
     * @return array<string,mixed>
     */
    public function report(int $year): array
    {
        // Same reading as the budget: the movement weighs the gross of the withholding (the tax
        // withheld is a cost even before the F24 is paid) and the F24 payment row is not a second
        // cost, it only moves the withheld money out of the wallet.
        $movements = $this->db->fetchAll(
            'SELECT direction, category, runts_line, account, transfer_account, movement_date,
                    ' . TreasuryService::BUDGET_AMOUNT_SQL . ' AS amount
             FROM treasury_movements
             WHERE approved_at IS NOT NULL AND superseded_at IS NULL AND YEAR(movement_date) = :y
               AND ' . TreasuryService::BUDGET_ROW_SQL . '
             ORDER BY movement_date ASC, id ASC',
            ['y' => $year]
        );

        $sections = [];
        foreach (self::SECTIONS as $letter => $section) {
            $sections[$letter] = [
                'label' => self::sectionLabel((string) $letter),
                'expense' => $section['expense'],
                'income' => $section['income'],
                'totals' => ['expense' => 0.0, 'income' => 0.0],
                'lines' => ['expense' => [], 'income' => []],
                'line_counts' => ['expense' => [], 'income' => []],
                'counts' => ['expense' => 0, 'income' => 0],
            ];
        }
        $investments = [
            'label' => self::sectionLabel('INV'),
            'expense' => self::INVESTMENTS['expense'],
            'income' => self::INVESTMENTS['income'],
            'totals' => ['expense' => 0.0, 'income' => 0.0],
            'lines' => ['expense' => [], 'income' => []],
            'line_counts' => ['expense' => [], 'income' => []],
            'counts' => ['expense' => 0, 'income' => 0],
        ];
        $totalExpense = 0.0;
        $totalIncome = 0.0;
        $internal = 0.0;
        $unclassified = [];

        foreach ($movements as $row) {
            $direction = (string) ($row['direction'] ?? '');
            $amount = (float) ($row['amount'] ?? 0);
            if ($direction === 'transfer') {
                $internal += $amount;
                continue;
            }
            if ($direction !== 'income' && $direction !== 'expense') {
                continue;
            }
            $category = (string) ($row['category'] ?? '');
            $explicitLine = strtoupper(trim((string) ($row['runts_line'] ?? '')));
            // A movement without an explicit Model D line (for example an imported row) stays
            // unclassified: the category alone is not enough to decide how the association reports it.
            $line = ($explicitLine !== '' && $explicitLine !== '__none__')
                ? self::normalizeLine($explicitLine, $category, $direction)
                : '';
            if ($line === self::INTERNAL_LINE) {
                $internal += $amount;
                continue;
            }
            $placed = false;
            foreach ($sections as $letter => $section) {
                if (!isset($section[$direction][$line])) {
                    continue;
                }
                $sections[$letter]['totals'][$direction] += $amount;
                $sections[$letter]['lines'][$direction][$line] = ($sections[$letter]['lines'][$direction][$line] ?? 0.0) + $amount;
                $sections[$letter]['line_counts'][$direction][$line] = ($sections[$letter]['line_counts'][$direction][$line] ?? 0) + 1;
                $sections[$letter]['counts'][$direction] += 1;
                $placed = true;
                break;
            }
            if ($placed) {
                if ($direction === 'income') {
                    $totalIncome += $amount;
                } else {
                    $totalExpense += $amount;
                }
                continue;
            }
            // Investments and financing are outside the operating totals of sections A–E, exactly
            // like the official workbook (rows 79–82).
            if (isset(self::INVESTMENTS[$direction][$line])) {
                $investments['totals'][$direction] += $amount;
                $investments['lines'][$direction][$line] = ($investments['lines'][$direction][$line] ?? 0.0) + $amount;
                $investments['line_counts'][$direction][$line] = ($investments['line_counts'][$direction][$line] ?? 0) + 1;
                $investments['counts'][$direction] += 1;
                continue;
            }
            // Unrecognized entry (legacy data or direction changed): reported, not lost.
            $unclassified[] = [
                'direction' => $direction,
                'category' => $category,
                'line' => $line,
                'amount' => $amount,
            ];
        }

        $balance = round($totalIncome - $totalExpense, 2);
        $investmentBalance = round($investments['totals']['income'] - $investments['totals']['expense'], 2);

        return [
            'year' => $year,
            'sections' => $sections,
            'investments' => $investments,
            'total_expense' => round($totalExpense, 2),
            'total_income' => round($totalIncome, 2),
            'balance' => $balance,
            'investment_expense' => round($investments['totals']['expense'], 2),
            'investment_income' => round($investments['totals']['income'], 2),
            'investment_balance' => $investmentBalance,
            'result' => round($balance + $investmentBalance, 2),
            'internal' => round($internal, 2),
            'movements' => count($movements),
            'unclassified' => $unclassified,
            'prospect' => [
                'opening' => $this->balances('YEAR(movement_date) < :y', $year),
                'closing' => $this->balances('YEAR(movement_date) <= :y', $year),
            ],
        ];
    }

    /**
     * Cash and bank balances (from approved transactions recorded).
     *
     * @return array{cash:float,bank:float,total:float}
     */
    private function balances(string $where, int $year): array
    {
        $rows = $this->db->fetchAll(
            'SELECT account, transfer_account, direction, amount
             FROM treasury_movements
             WHERE approved_at IS NOT NULL AND superseded_at IS NULL AND ' . $where,
            ['y' => $year]
        );
        $balances = [];
        foreach ($rows as $row) {
            $account = (string) ($row['account'] ?? '');
            $direction = (string) ($row['direction'] ?? '');
            $amount = (float) ($row['amount'] ?? 0);
            if ($account !== '') {
                $balances[$account] = ($balances[$account] ?? 0.0)
                    + ($direction === 'income' ? $amount : -$amount);
            }
            $target = (string) ($row['transfer_account'] ?? '');
            if ($direction === 'transfer' && $target !== '') {
                $balances[$target] = ($balances[$target] ?? 0.0) + $amount;
            }
        }
        $cash = round((float) ($balances['cash'] ?? 0), 2);
        $bank = 0.0;
        foreach ($balances as $account => $balance) {
            if ($account !== 'cash') {
                $bank += (float) $balance;
            }
        }
        $bank = round($bank, 2);
        return ['cash' => $cash, 'bank' => $bank, 'total' => round($cash + $bank, 2)];
    }
}
