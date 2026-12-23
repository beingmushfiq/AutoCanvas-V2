import { Search, X } from 'lucide-react'
import { useState, type FormEvent } from 'react'
import { cn } from '../../lib/cn.ts'

/**
 * The toolbar search field: compact, labelled for assistive technology, and committed on Enter or
 * blur so the list doesn't refetch on every keystroke. Escape or the clear button resets it.
 */
export function SearchInput({
  label,
  value,
  onCommit,
  placeholder,
  clearLabel,
  className,
}: {
  label: string
  /** The committed value (from the URL or filters). */
  value: string
  onCommit: (value: string) => void
  placeholder?: string
  clearLabel: string
  className?: string
}) {
  const [draft, setDraft] = useState(value)
  const [committed, setCommitted] = useState(value)
  // Follow outside changes (a saved view applied, the URL edited) without an effect.
  if (value !== committed) {
    setCommitted(value)
    setDraft(value)
  }
  const commit = (next: string) => {
    if (next.trim() !== value) onCommit(next.trim())
  }

  return (
    <form
      role="search"
      className={cn('relative w-full sm:w-72', className)}
      onSubmit={(event: FormEvent) => {
        event.preventDefault()
        commit(draft)
      }}
    >
      <Search
        aria-hidden
        className="pointer-events-none absolute start-2.5 top-1/2 size-3.5 -translate-y-1/2 text-fg-subtle"
      />
      <input
        type="search"
        aria-label={label}
        placeholder={placeholder ?? label}
        value={draft}
        onChange={(event) => setDraft(event.target.value)}
        onBlur={() => commit(draft)}
        onKeyDown={(event) => {
          if (event.key === 'Escape' && draft) {
            event.preventDefault()
            setDraft('')
            commit('')
          }
        }}
        className="h-8 w-full rounded-control border border-border-strong bg-surface ps-8 pe-8 text-[13px] text-fg placeholder:text-fg-subtle [&::-webkit-search-cancel-button]:hidden"
      />
      {draft && (
        <button
          type="button"
          aria-label={clearLabel}
          onClick={() => {
            setDraft('')
            commit('')
          }}
          className="absolute end-1.5 top-1/2 inline-flex size-5 -translate-y-1/2 items-center justify-center rounded text-fg-subtle hover:text-fg"
        >
          <X aria-hidden className="size-3.5" />
        </button>
      )}
    </form>
  )
}
