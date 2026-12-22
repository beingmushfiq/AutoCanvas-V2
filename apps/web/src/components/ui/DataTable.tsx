import { flexRender, type SortingState } from '@tanstack/react-table'
import { getCoreRowModel, getSortedRowModel, useLegacyTable } from '@tanstack/react-table/legacy'
import type { ReactNode } from 'react'
import { ArrowDown, ArrowUp, ChevronsUpDown } from 'lucide-react'
import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { cn } from '../../lib/cn.ts'

export interface StudioColumn<TData extends object> {
  id: string
  header: string
  accessorKey?: keyof TData & string
  accessorFn?: (row: TData) => unknown
  cell?: (row: TData) => ReactNode
  enableSorting?: boolean
}

interface DataTableProps<TData extends object> {
  data: TData[]
  columns: StudioColumn<TData>[]
  caption?: string
  emptyMessage?: string
  className?: string
  dense?: boolean
  onRowClick?: (row: TData) => void
}

/**
 * Reusable Editorial Studio data grid powered by TanStack Table.
 * Architectural single-pixel hairlines, sticky headers, sortable columns, and tabular numerals.
 */
export function DataTable<TData extends object>({
  data,
  columns,
  caption,
  emptyMessage,
  className,
  dense = false,
  onRowClick,
}: DataTableProps<TData>) {
  const { t } = useTranslation()
  const [sorting, setSorting] = useState<SortingState>([])

  const table = useLegacyTable({
    data,
    columns: columns.map((col) => ({
      id: col.id,
      header: () => col.header,
      accessorFn: (row: TData) =>
        col.accessorFn ? col.accessorFn(row) : col.accessorKey ? row[col.accessorKey] : undefined,
      cell: col.cell
        ? ({ row }: { row: { original: TData } }) => col.cell!(row.original)
        : ({ getValue }: { getValue: () => unknown }) => {
            const val = getValue()
            return val === null || val === undefined || val === '' ? '—' : String(val)
          },
      enableSorting: col.enableSorting ?? true,
    })),
    state: { sorting },
    onSortingChange: setSorting,
    getCoreRowModel: getCoreRowModel(),
    getSortedRowModel: getSortedRowModel(),
  })

  const rows = table.getRowModel().rows

  return (
    <div
      className={cn(
        'w-full overflow-x-auto rounded-card border border-border bg-surface',
        className,
      )}
    >
      <table className="w-full border-collapse text-start text-sm">
        {caption && <caption className="sr-only">{caption}</caption>}
        <thead className="sticky top-0 z-10 border-b border-border bg-surface-muted/65 backdrop-blur-sm">
          {table.getHeaderGroups().map((headerGroup) => (
            <tr key={headerGroup.id}>
              {headerGroup.headers.map((header) => {
                const canSort = header.column.getCanSort()
                const sorted = header.column.getIsSorted()
                return (
                  <th
                    key={header.id}
                    scope="col"
                    aria-sort={
                      sorted === 'asc' ? 'ascending' : sorted === 'desc' ? 'descending' : 'none'
                    }
                    className={cn(
                      'text-start text-xs font-medium tracking-wide text-fg-muted uppercase',
                      dense ? 'px-3 py-2' : 'px-4 py-2.5',
                    )}
                  >
                    {header.isPlaceholder ? null : canSort ? (
                      <button
                        type="button"
                        onClick={header.column.getToggleSortingHandler()}
                        className="inline-flex items-center gap-1.5 rounded-sm transition-colors hover:text-fg focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent-anchor"
                      >
                        {flexRender(header.column.columnDef.header, header.getContext())}
                        {sorted === 'asc' ? (
                          <ArrowUp aria-hidden className="size-3.5 text-accent" />
                        ) : sorted === 'desc' ? (
                          <ArrowDown aria-hidden className="size-3.5 text-accent" />
                        ) : (
                          <ChevronsUpDown aria-hidden className="size-3.5 opacity-45" />
                        )}
                      </button>
                    ) : (
                      flexRender(header.column.columnDef.header, header.getContext())
                    )}
                  </th>
                )
              })}
            </tr>
          ))}
        </thead>
        <tbody className="divide-y divide-border/70">
          {rows.length === 0 ? (
            <tr>
              <td colSpan={columns.length} className="px-4 py-10 text-center text-sm text-fg-muted">
                {emptyMessage ?? t('dataTable.empty')}
              </td>
            </tr>
          ) : (
            rows.map((row) => (
              <tr
                key={row.id}
                onClick={onRowClick ? () => onRowClick(row.original) : undefined}
                className={cn(
                  'transition-colors hover:bg-surface-muted/45',
                  onRowClick && 'cursor-pointer',
                )}
              >
                {row.getVisibleCells().map((cell) => (
                  <td
                    key={cell.id}
                    className={cn('align-middle text-fg', dense ? 'px-3 py-2' : 'px-4 py-3')}
                  >
                    {flexRender(cell.column.columnDef.cell, cell.getContext())}
                  </td>
                ))}
              </tr>
            ))
          )}
        </tbody>
      </table>
    </div>
  )
}
