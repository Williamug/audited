/*
 * Audited UI. Plain JavaScript, no build step and no dependencies.
 *
 *   <audited-timeline src="{{ $invoice->auditTimelineUrl() }}"></audited-timeline>
 *
 * The same tag works in Blade, Vue, React and Svelte. Styles live in a shadow
 * root, so they neither need Tailwind nor clash with the page. Theme it with the
 * --audited-* CSS variables.
 */
(() => {
  if (customElements.get('audited-timeline')) return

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
        const response = await fetch(url, {
          headers: { Accept: 'application/json' }, credentials: 'same-origin', signal: request.signal,
        })

        if (response.status === 403) throw new Error('This history link has expired. Reload the page.')
        if (!response.ok) throw new Error(`History could not be loaded (HTTP ${response.status}).`)

        const { entries, has_more } = await response.json()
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
      const date = new Date(entry.created_at)
      const time = el('time', '', relativeTime(date))
      time.dateTime = entry.created_at
      time.title = date.toLocaleString(document.documentElement.lang || undefined)

      const head = el('div', 'head')
      head.append(el('span', 'action', entry.action_label), el('span', 'muted', entry.module), time)
      item.append(head, el('p', '', entry.description))

      if (entry.actor) {
        const type = entry.actor_type && entry.actor_type !== 'user' ? ` (${entry.actor_type})` : ''
        item.append(el('p', 'muted', entry.actor + type))
      }
      if (entry.changes?.length) item.append(this.#changes(entry.changes))

      return item
    }

    #changes(changes) {
      const table = el('table')
      const head = table.createTHead().insertRow()
      for (const label of ['Field', 'Before', 'After']) {
        const cell = el('th', '', label)
        cell.scope = 'col'
        head.append(cell)
      }
      const body = table.createTBody()
      for (const change of changes) {
        const row = body.insertRow()
        row.append(el('td', '', change.field), el('td', '', change.before), el('td', '', change.after))
      }
      const scroll = el('div', 'scroll')
      scroll.append(table)
      return scroll
    }
  }

  customElements.define('audited-timeline', AuditedTimeline)
})()
