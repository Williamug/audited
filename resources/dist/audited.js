/*
 * Audited UI. Plain JavaScript, no build step and no dependencies.
 *
 *   <audited-timeline src="{{ $invoice->auditTimelineUrl() }}"></audited-timeline>
 *   <audited-log-table></audited-log-table>
 *
 * The same tags work in Blade, Vue, React and Svelte. Styles live in a shadow
 * root, so they neither need Tailwind nor clash with the page. Theme it with the
 * --audited-* CSS variables.
 */
(() => {
  if (customElements.get('audited-timeline')) return

  // Data routes sit next to this script, whatever prefix the application uses.
  const BASE = document.currentScript?.src ?? document.baseURI

  const CSS = `
    /* Colours mix with the page's own text colour, so light and dark both work
       however the page switches between them. */
    :host {
      --_muted: var(--audited-muted, color-mix(in srgb, currentColor 65%, transparent));
      --_line: var(--audited-border, color-mix(in srgb, currentColor 18%, transparent));
      --_accent: var(--audited-accent, color-mix(in srgb, #3b82f6 70%, currentColor));
      display: block; color: var(--audited-text, inherit);
      font-family: var(--audited-font, inherit); font-size: 14px; line-height: 1.5;
    }
    :host([hidden]) { display: none; }
    ol { list-style: none; margin: 0; padding: 0; }
    li { position: relative; padding: 0 0 20px 24px; }
    li::before { content: ''; position: absolute; left: 4px; top: 7px; width: 8px; height: 8px; border-radius: 50%; background: var(--tone, var(--_muted)); }
    li:not(:last-child)::after { content: ''; position: absolute; left: 7.5px; top: 20px; bottom: -4px; width: 1px; background: var(--_line); }
    .head { display: flex; flex-wrap: wrap; gap: 2px 8px; align-items: baseline; }
    .action { font-weight: 600; color: var(--tone, inherit); }
    .muted, time { color: var(--_muted); font-size: 12px; }
    time { margin-left: auto; white-space: nowrap; }
    p { margin: 0; overflow-wrap: anywhere; }
    .filters { display: flex; flex-wrap: wrap; gap: 8px; margin-bottom: 16px; }
    .filters input, .filters select { font: inherit; color: inherit; background: transparent; border: 1px solid var(--_line); border-radius: 6px; padding: 6px 8px; min-width: 0; }
    .filters option { color: #111827; background: #fff; }
    .filters [type=search] { flex: 1 1 220px; }
    .filters label { display: flex; align-items: center; gap: 6px; }
    .filters :focus-visible { outline: 2px solid var(--_accent); }
    .logs { font-size: 14px; }
    .logs > * > tr > * { padding: 8px 16px 8px 0; overflow-wrap: break-word; vertical-align: middle; }
    .logs .wide { min-width: 220px; }
    .nowrap { white-space: nowrap; }
    .detail > td { padding: 4px 0 16px 16px !important; }
    dl { display: grid; grid-template-columns: max-content 1fr; gap: 2px 16px; margin: 8px 0 0; font-size: 12px; }
    dt { color: var(--_muted); }
    dd { margin: 0; overflow-wrap: anywhere; }
    .pages { display: flex; gap: 8px; align-items: center; margin-top: 16px; }
    .scroll { overflow-x: auto; margin-top: 8px; }
    table { border-collapse: collapse; width: 100%; font-size: 12px; }
    th, td { text-align: left; vertical-align: top; padding: 4px 12px 4px 0; border-bottom: 1px solid var(--_line); overflow-wrap: anywhere; }
    th { color: var(--_muted); font-weight: 500; }
    button { font: inherit; color: var(--_accent); background: none; border: 1px solid var(--_line); border-radius: 6px; padding: 4px 12px; cursor: pointer; }
    button:disabled { opacity: .6; cursor: default; }
    button:focus-visible { outline: 2px solid var(--_accent); outline-offset: 2px; }
    .create, .approve, .restore, .login { --tone: color-mix(in srgb, #16a34a 65%, currentColor); }
    .update, .export, .view_report { --tone: color-mix(in srgb, #6366f1 65%, currentColor); }
    .delete, .force_delete, .failed_login, .reject { --tone: color-mix(in srgb, #ef4444 65%, currentColor); }
  `

  // Everything is written as text, never as HTML: log entries hold user input.
  const el = (tag, className, text) => {
    const node = document.createElement(tag)
    if (className) node.className = className
    if (text !== undefined && text !== null) node.textContent = text
    return node
  }

  const UNITS = [['year', 31536000], ['month', 2592000], ['day', 86400], ['hour', 3600], ['minute', 60]]

  const relativeTime = (date) => {
    const seconds = Math.round((date - Date.now()) / 1000)
    const format = new Intl.RelativeTimeFormat(document.documentElement.lang || undefined, { numeric: 'auto' })
    const unit = UNITS.find(([, size]) => Math.abs(seconds) >= size)
    return unit ? format.format(Math.round(seconds / unit[1]), unit[0]) : format.format(seconds, 'second')
  }

  const timeElement = (iso, text) => {
    const date = new Date(iso)
    const time = el('time', '', text(date))
    time.dateTime = iso
    time.title = date.toLocaleString(document.documentElement.lang || undefined)
    return time
  }

  const actionClass = (action) => 'action ' + (/^[\w-]+$/.test(action) ? action : '')

  const actorText = (entry) => {
    const type = entry.actor_type && entry.actor_type !== 'user' ? ` (${entry.actor_type})` : ''
    return entry.actor ? entry.actor + type : ''
  }

  const headerRow = (table, labels) => {
    const row = table.createTHead().insertRow()
    for (const label of labels) {
      const cell = el('th', 'nowrap', label)
      cell.scope = 'col'
      row.append(cell)
    }
  }

  const changesTable = (changes) => {
    const table = el('table')
    headerRow(table, ['Field', 'Before', 'After'])
    const body = table.createTBody()
    for (const change of changes) {
      body.insertRow().append(el('td', '', change.field), el('td', '', change.before), el('td', '', change.after))
    }
    const scroll = el('div', 'scroll')
    scroll.append(table)
    return scroll
  }

  const getJson = async (url, signal, forbidden) => {
    const response = await fetch(url, { headers: { Accept: 'application/json' }, credentials: 'same-origin', signal })
    if (response.status === 401 || response.status === 419) throw new Error('Your session has ended. Sign in and reload the page.')
    if (response.status === 403) throw new Error(forbidden)
    if (!response.ok) throw new Error(`History could not be loaded (HTTP ${response.status}).`)
    return response.json()
  }

  class AuditedTimeline extends HTMLElement {
    static observedAttributes = ['src']

    #list = el('ol')
    #status = el('p', 'muted')
    #more = el('button', '', 'Show more')
    #request = null
    #page = 0

    constructor() {
      super()
      const style = el('style', '', CSS)
      this.#status.setAttribute('role', 'status')
      this.#more.type = 'button'
      this.#more.hidden = true
      this.#more.addEventListener('click', () => this.#load(this.#page + 1))
      this.attachShadow({ mode: 'open' }).append(style, this.#list, this.#status, this.#more)
    }

    // Frameworks may set a property instead of an attribute, so support both.
    get src() { return this.getAttribute('src') }
    set src(value) { value ? this.setAttribute('src', value) : this.removeAttribute('src') }

    connectedCallback() { this.reload() }
    disconnectedCallback() { this.#request?.abort() }
    attributeChangedCallback(_, before, after) { if (this.isConnected && before !== after) this.reload() }

    reload() {
      this.#list.replaceChildren()
      this.#more.hidden = true
      if (this.src) this.#load(1)
      else this.#say('')
    }

    #say(message) {
      this.#status.textContent = message
      this.#status.hidden = !message
    }

    async #load(page) {
      this.#request?.abort()
      const request = this.#request = new AbortController()
      this.#more.disabled = true
      if (page === 1) this.#say('Loading…')

      try {
        const url = new URL(this.src, document.baseURI)
        url.searchParams.set('page', page)
        const { entries, has_more } = await getJson(url, request.signal, 'This history link has expired. Reload the page.')
        if (request.signal.aborted) return

        this.#page = page
        this.#list.append(...entries.map((entry) => this.#entry(entry)))
        this.#more.hidden = !has_more
        this.#say(this.#list.childElementCount ? '' : 'No history yet.')
      } catch (error) {
        if (request.signal.aborted) return
        this.#say(error.message)
      } finally {
        if (!request.signal.aborted) this.#more.disabled = false
      }
    }

    #entry(entry) {
      const item = el('li', /^[\w-]+$/.test(entry.action) ? entry.action : '')
      const head = el('div', 'head')
      head.append(el('span', 'action', entry.action_label), el('span', 'muted', entry.module), timeElement(entry.created_at, relativeTime))
      item.append(head, el('p', '', entry.description))

      if (entry.actor) item.append(el('p', 'muted', actorText(entry)))
      if (entry.changes?.length) item.append(changesTable(entry.changes))

      return item
    }
  }

  class AuditedLogTable extends HTMLElement {
    #filters = el('form', 'filters')
    #body
    #status = el('p', 'muted')
    #pages = el('div', 'pages')
    #previous = el('button', '', 'Previous')
    #next = el('button', '', 'Next')
    #pageLabel = el('span', 'muted')
    #clear = el('button', '', 'Clear filters')
    #request = null
    #timer = null
    #page = 1
    #started = false

    constructor() {
      super()
      const table = el('table', 'logs')
      headerRow(table, ['Time', 'User', 'Action', 'Module', 'Description', 'Platform', 'Details'])
      this.#body = table.createTBody()
      const scroll = el('div', 'scroll')
      scroll.append(table)

      this.#status.setAttribute('role', 'status')
      for (const button of [this.#previous, this.#next, this.#clear]) button.type = 'button'
      this.#previous.addEventListener('click', () => this.#load(this.#page - 1))
      this.#next.addEventListener('click', () => this.#load(this.#page + 1))
      this.#clear.addEventListener('click', () => { this.#filters.reset(); this.#load(1) })
      this.#pages.append(this.#previous, this.#pageLabel, this.#next)
      this.#pages.hidden = true

      this.#buildFilters()
      this.attachShadow({ mode: 'open' }).append(el('style', '', CSS + '[hidden] { display: none !important; }'), this.#filters, scroll, this.#status, this.#pages)
    }

    connectedCallback() {
      if (!this.#started) this.#loadFilters()
      this.#started = true
      this.#load(1)
    }

    disconnectedCallback() {
      clearTimeout(this.#timer)
      this.#request?.abort()
    }

    #buildFilters() {
      const search = el('input')
      search.type = 'search'
      search.name = 'search'
      search.maxLength = 200
      search.placeholder = 'Search user, description or IP address'
      search.setAttribute('aria-label', search.placeholder)

      const select = (name, label) => {
        const node = el('select')
        node.name = name
        node.setAttribute('aria-label', label)
        node.append(new Option(`Any ${label}`, ''))
        return node
      }
      const platform = select('platform', 'platform')
      platform.append(new Option('Web', 'web'), new Option('Mobile', 'mobile'), new Option('CLI', 'cli'))
      const level = select('level', 'level')
      level.hidden = true

      const date = (name, text) => {
        const input = el('input')
        input.type = 'date'
        input.name = name
        const label = el('label', 'muted', text)
        label.append(input)
        return label
      }

      this.#filters.append(search, select('action', 'action'), select('module', 'module'), level, platform,
        date('dateFrom', 'From'), date('dateTo', 'To'), this.#clear)
      this.#clear.hidden = true
      this.#filters.addEventListener('submit', (event) => { event.preventDefault(); this.#load(1) })
      this.#filters.addEventListener('input', (event) => {
        clearTimeout(this.#timer)
        this.#timer = setTimeout(() => this.#load(1), event.target.type === 'search' ? 300 : 0)
      })
    }

    async #loadFilters() {
      try {
        const { actions, modules, levels } = await getJson(new URL('filters', BASE), undefined, '')
        const { action, module, level } = this.#filters.elements
        action.append(...actions.map(({ value, label }) => new Option(label, value)))
        module.append(...modules.map((value) => new Option(value, value)))
        level.append(...levels.map((value) => new Option(value, value)))
        level.hidden = !levels.length
      } catch {
        // The table itself reports the problem; the menus just stay empty.
      }
    }

    async #load(page) {
      clearTimeout(this.#timer)
      this.#request?.abort()
      const request = this.#request = new AbortController()
      const url = new URL('logs', BASE)
      for (const [name, value] of new FormData(this.#filters)) if (value) url.searchParams.set(name, value)
      this.#clear.hidden = ![...url.searchParams].length
      url.searchParams.set('page', page)
      this.#previous.disabled = this.#next.disabled = true
      this.#say('Loading…')

      try {
        const { entries, has_more } = await getJson(url, request.signal, 'You do not have permission to view audit logs.')
        if (request.signal.aborted) return
        this.#page = page
        this.#body.replaceChildren(...entries.flatMap((entry) => this.#rows(entry)))
        this.#say(entries.length ? '' : 'No audit logs found.')
        this.#previous.disabled = page === 1
        this.#next.disabled = !has_more
        this.#pageLabel.textContent = `Page ${page}`
        this.#pages.hidden = page === 1 && !has_more
      } catch (error) {
        if (request.signal.aborted) return
        this.#body.replaceChildren()
        this.#pages.hidden = true
        this.#say(error.message)
      }
    }

    #say(message) {
      this.#status.textContent = message
      this.#status.hidden = !message
    }

    #rows(entry) {
      const row = el('tr')
      const detail = el('tr', 'detail')
      detail.hidden = true

      const time = el('td', 'nowrap')
      time.append(timeElement(entry.created_at, (date) => date.toLocaleString(document.documentElement.lang || undefined, { dateStyle: 'medium', timeStyle: 'short' })))
      const actor = el('td', '', actorText(entry) || '—')
      if (entry.actor_level) actor.append(el('p', 'muted', entry.actor_level))
      const action = el('td', 'nowrap')
      action.append(el('span', actionClass(entry.action), entry.action_label))

      const toggle = el('button', '', 'View')
      toggle.type = 'button'
      toggle.setAttribute('aria-expanded', 'false')
      toggle.setAttribute('aria-label', `View details: ${entry.description}`)
      toggle.addEventListener('click', () => {
        if (!detail.firstChild) detail.append(this.#detail(entry))
        detail.hidden = !detail.hidden
        toggle.textContent = detail.hidden ? 'View' : 'Close'
        toggle.setAttribute('aria-expanded', String(!detail.hidden))
      })
      const buttons = el('td')
      buttons.append(toggle)

      row.append(time, actor, action, el('td', '', entry.module), el('td', 'wide', entry.description), el('td', 'muted', entry.platform), buttons)
      return [row, detail]
    }

    #detail(entry) {
      const cell = el('td')
      cell.colSpan = 7
      if (entry.changes.length) cell.append(changesTable(entry.changes))
      const list = el('dl')
      for (const { label, value } of entry.details) list.append(el('dt', '', label), el('dd', '', value))
      cell.append(list)
      return cell
    }
  }

  customElements.define('audited-timeline', AuditedTimeline)
  customElements.define('audited-log-table', AuditedLogTable)
})()
