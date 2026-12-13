import { Check, ChevronDown, Layers, Plus } from 'lucide-react'
import { DropdownMenu } from 'radix-ui'
import { useTranslation } from 'react-i18next'
import { useNavigate } from 'react-router'
import { useWorkspace } from '../workspaces/workspaceStore.ts'
import { useActiveBrand } from './activeBrand.ts'

const itemClass =
  'flex h-9 cursor-default items-center gap-2.5 rounded-md px-2.5 text-sm text-fg outline-none select-none data-highlighted:bg-surface-muted'

export function BrandSelector() {
  const { t } = useTranslation()
  const navigate = useNavigate()
  const { can } = useWorkspace()
  const { brands, active, setActive } = useActiveBrand()

  return (
    <DropdownMenu.Root>
      <DropdownMenu.Trigger
        aria-label={t('brands.selector.label', { name: active?.name ?? t('topBar.allBrands') })}
        className="inline-flex h-8 max-w-44 items-center gap-1.5 rounded-control px-2.5 text-sm font-medium text-fg hover:bg-surface-muted"
      >
        <span className="truncate">{active?.name ?? t('topBar.allBrands')}</span>
        <ChevronDown aria-hidden className="size-4 shrink-0 text-fg-muted" />
      </DropdownMenu.Trigger>
      <DropdownMenu.Portal>
        <DropdownMenu.Content
          align="start"
          sideOffset={6}
          className="z-50 w-64 rounded-control border border-border bg-surface-raised p-1 shadow-float"
        >
          <DropdownMenu.RadioGroup
            value={active?.id ?? ''}
            onValueChange={(id) => setActive(id || null)}
          >
            <DropdownMenu.RadioItem value="" className={itemClass}>
              <Layers aria-hidden className="size-4 text-fg-muted" />
              <span className="flex-1">{t('topBar.allBrands')}</span>
              <DropdownMenu.ItemIndicator>
                <Check aria-hidden className="size-4 text-accent" />
              </DropdownMenu.ItemIndicator>
            </DropdownMenu.RadioItem>
            {brands.map((brand) => (
              <DropdownMenu.RadioItem key={brand.id} value={brand.id} className={itemClass}>
                <span
                  aria-hidden
                  className="flex size-4 items-center justify-center rounded bg-accent/15 text-[10px] font-semibold text-accent"
                >
                  {brand.name.slice(0, 1).toUpperCase()}
                </span>
                <span className="min-w-0 flex-1 truncate">{brand.name}</span>
                <DropdownMenu.ItemIndicator>
                  <Check aria-hidden className="size-4 text-accent" />
                </DropdownMenu.ItemIndicator>
              </DropdownMenu.RadioItem>
            ))}
          </DropdownMenu.RadioGroup>
          {brands.length === 0 && (
            <p className="px-2.5 py-1.5 text-xs text-fg-muted">{t('brands.selector.none')}</p>
          )}
          {can('brand.manage') && (
            <>
              <DropdownMenu.Separator className="my-1 h-px bg-border" />
              <DropdownMenu.Item
                className={itemClass}
                onSelect={() => void navigate('/brands?create=1')}
              >
                <Plus aria-hidden className="size-4 text-fg-muted" />
                {t('brands.create.menu')}
              </DropdownMenu.Item>
            </>
          )}
        </DropdownMenu.Content>
      </DropdownMenu.Portal>
    </DropdownMenu.Root>
  )
}
