<x-dynamic-component :component="$layout" title="Audit log">
    <audited-log-table></audited-log-table>
    <noscript>The audit log needs JavaScript.</noscript>
    @auditedScripts
</x-dynamic-component>
