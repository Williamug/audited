{{--
    Styles for the Blade and Livewire components. No Tailwind needed.

    "html body :where(...)" is deliberate. It outranks the element resets in
    Tailwind and Bootstrap, but any ordinary class selector in the application,
    such as .audited-action-badge { ... }, still overrides it.

    The --_a-* colours are registered, so a value that is not a colour (DaisyUI's
    --border is a width) is ignored and the fallback set on .audited-ui is kept.
--}}
<style{!! \Williamug\Audited\Support\UiScript::nonce() !!}>
@property --_a-line { syntax: '<color>'; inherits: true; initial-value: #8884; }
@property --_a-muted { syntax: '<color>'; inherits: true; initial-value: gray; }
@property --_a-accent { syntax: '<color>'; inherits: true; initial-value: gray; }
@property --_a-radius { syntax: '<length>'; inherits: true; initial-value: 6px; }

html body :where(.audited-ui) {
    --_a-line: color-mix(in srgb, currentColor 18%, transparent);
    --_a-muted: color-mix(in srgb, currentColor 65%, transparent);
    --_a-accent: currentColor;
    --_a-radius: 6px;
    color: var(--audited-text, inherit); font-family: var(--audited-font, inherit);
    font-size: var(--audited-font-size, 14px); line-height: 1.5;
}
html body :where(.audited-ui > .audited-ui-theme) {
    --_a-line: var(--audited-border, var(--border, var(--color-border, var(--bs-border-color))));
    --_a-muted: var(--audited-muted, var(--muted-foreground, var(--color-muted-foreground, var(--bs-secondary-color))));
    --_a-accent: var(--audited-accent, var(--primary, var(--color-primary, var(--color-accent, var(--bs-primary)))));
    --_a-radius: var(--audited-radius, calc(var(--radius, var(--radius-field, var(--bs-border-radius))) * 0.8));
}
html body :where(.dark, [data-theme="dark"], [data-bs-theme="dark"]) :where(.audited-ui) { color-scheme: dark; }
html:where(.dark, [data-theme="dark"], [data-bs-theme="dark"]) body :where(.audited-ui) { color-scheme: dark; }

html body :where(.audited-ui) :where(p, ul, dl, dd, h4) { margin: 0; padding: 0; }
html body :where(.audited-ui) :where(p, td, dd) { overflow-wrap: break-word; }
html body :where(.audited-ui-muted, .audited-module-label, .audited-timeline-actor, .audited-timestamp, .audited-timeline-empty) { color: var(--_a-muted); font-size: 12px; }
html body :where(.audited-ui-scroll) { overflow-x: auto; }

html body :where(.audited-ui) :where(table) { width: 100%; border-collapse: collapse; margin: 0; color: inherit; }
html body :where(.audited-ui) :where(th, td) { padding: 8px 16px 8px 0; text-align: left; vertical-align: middle; border: 0; border-bottom: 1px solid var(--_a-line); color: inherit; }
html body :where(.audited-ui) :where(th) { font-weight: 500; color: var(--_a-muted); white-space: nowrap; }
html body :where(.audited-ui-nowrap) { white-space: nowrap; }
html body :where(.audited-ui-wide) { min-width: 220px; }

html body :where(.audited-values-diff) { margin-top: 8px; overflow-x: auto; font-size: 12px; }
html body :where(.audited-values-diff) :where(th, td) { padding: 4px 12px 4px 0; vertical-align: top; }

html body :where(.audited-action-badge, .audited-causer-badge) {
    display: inline-block; padding: 1px 8px; border-radius: var(--_a-radius); white-space: nowrap;
    font-size: 12px; font-weight: 600; color: var(--_a-tone, inherit);
    background: color-mix(in srgb, var(--_a-tone, currentColor) 13%, transparent);
}
html body :where(.audited-causer-badge) { font-weight: 400; }
html body :where([data-audited-action="create"], [data-audited-action="approve"], [data-audited-action="restore"], [data-audited-action="login"]) { --_a-tone: color-mix(in srgb, #16a34a 65%, currentColor); }
html body :where([data-audited-action="update"], [data-audited-action="export"], [data-audited-action="view_report"]) { --_a-tone: color-mix(in srgb, #6366f1 65%, currentColor); }
html body :where([data-audited-action="delete"], [data-audited-action="force_delete"], [data-audited-action="failed_login"], [data-audited-action="reject"]) { --_a-tone: color-mix(in srgb, #ef4444 65%, currentColor); }

html body :where(.audited-ui) :where(button, input, select) {
    font: inherit; line-height: 1.5; color: inherit; background-color: transparent; box-shadow: none;
    border: 1px solid var(--_a-line); border-radius: var(--_a-radius); padding: 6px 8px; min-width: 0; width: auto; margin: 0;
}
/* Same strength as the [type=date] rules in Tailwind's forms plugin. */
.audited-log-table-date { background-color: transparent; border-color: var(--_a-line); border-radius: var(--_a-radius); padding: 6px 8px; font-size: inherit; }
html body :where(.audited-ui) :where(button) { padding: 4px 12px; cursor: pointer; }
html body :where(.audited-ui) :where(button:hover:not(:disabled)) { border-color: var(--_a-accent); background-color: color-mix(in srgb, currentColor 6%, transparent); }
html body :where(.audited-ui) :where(button:disabled) { opacity: .6; cursor: default; }
html body :where(.audited-ui) :where(button[aria-current]) { border-color: var(--_a-accent); font-weight: 600; }
html body :where(.audited-ui) :where(button, input, select):focus-visible { outline: 2px solid var(--_a-accent); outline-offset: 1px; }
html body :where(.audited-ui) :where(option) { color: CanvasText; background: Canvas; }
html body :where(.audited-ui) :where(select) {
    appearance: none; padding-right: 28px; background-repeat: no-repeat; background-size: 5px 5px;
    background-image: linear-gradient(45deg, transparent 50%, currentColor 50%), linear-gradient(135deg, currentColor 50%, transparent 50%);
    background-position: right 14px center, right 9px center;
}

html body :where(.audited-log-table-filters) { display: flex; flex-wrap: wrap; gap: 8px; margin-bottom: 16px; }
html body :where(.audited-log-table-filters) :where(label) { display: flex; align-items: center; gap: 6px; margin: 0; }
html body :where(.audited-ui) :where(.audited-log-table-search) { flex: 1 1 220px; }
html body :where(.audited-log-table-detail) :where(h4) { font-size: 12px; font-weight: 600; margin-top: 12px; }
html body :where(.audited-log-table-detail > td) { padding: 4px 0 16px 16px; }
html body :where(.audited-ui) :where(dl) { display: grid; grid-template-columns: max-content minmax(0, 1fr); gap: 2px 16px; margin-top: 4px; font-size: 12px; }
html body :where(.audited-ui) :where(dt) { color: var(--_a-muted); font-weight: 400; }
html body :where(.audited-ui-pages) { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; margin-top: 16px; }

html body :where(.audited-timeline-list) { list-style: none; }
html body :where(.audited-timeline-entry) { position: relative; padding: 0 0 20px 24px; list-style: none; }
html body :where(.audited-timeline-dot) { position: absolute; left: 4px; top: 7px; width: 8px; height: 8px; border-radius: 50%; background: var(--_a-tone, var(--_a-muted)); }
html body :where(.audited-timeline-connector) { position: absolute; left: 7.5px; top: 20px; bottom: -4px; width: 1px; background: var(--_a-line); }
html body :where(.audited-timeline-head) { display: flex; flex-wrap: wrap; gap: 2px 8px; align-items: baseline; }
html body :where(.audited-timestamp) { margin-left: auto; white-space: nowrap; }
</style>
{{--
    Not used by the components any more. Kept so Tailwind still generates the badge
    colours for applications that published these views before v3.4.0:
    bg-blue-100 bg-cyan-100 bg-gray-100 bg-green-100 bg-indigo-100 bg-orange-100
    bg-purple-100 bg-red-100 bg-red-200 bg-teal-100 bg-yellow-100 dark:bg-blue-900/30
    dark:bg-cyan-900/30 dark:bg-gray-700 dark:bg-gray-800 dark:bg-green-900/30 dark:bg-indigo-900/30 dark:bg-orange-900/30
    dark:bg-purple-900/30 dark:bg-red-900/30 dark:bg-red-900/50 dark:bg-teal-900/30 dark:bg-yellow-900/30 dark:text-blue-400
    dark:text-cyan-400 dark:text-gray-300 dark:text-gray-400 dark:text-green-400 dark:text-indigo-400 dark:text-orange-400
    dark:text-purple-400 dark:text-red-300 dark:text-red-400 dark:text-teal-400 dark:text-yellow-400 text-blue-700
    text-cyan-700 text-gray-600 text-gray-700 text-green-700 text-indigo-700 text-orange-700
    text-purple-700 text-red-700 text-red-800 text-teal-700 text-yellow-700
--}}
