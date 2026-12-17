import { screen, waitFor } from '@testing-library/react'
import { useState } from 'react'
import { describe, expect, it, vi } from 'vitest'
import { expectNoA11yViolations } from '../../test/axe.ts'
import { renderWithProviders } from '../../test/render.tsx'
import { Button } from '../ui/Button.tsx'
import { Menu } from '../ui/Menu.tsx'
import { Select } from '../ui/Select.tsx'
import { Tooltip } from '../ui/Tooltip.tsx'
import { useToast } from '../ui/Toast.tsx'

describe('Menu keyboard operation', () => {
  it('opens on Enter, activates an item with the keyboard and restores focus to the trigger', async () => {
    const duplicate = vi.fn<() => void>()
    const archive = vi.fn<() => void>()
    const { user } = renderWithProviders(
      <Menu
        label="Draft actions"
        trigger={<Button>Actions</Button>}
        items={[
          { id: 'dup', label: 'Duplicate', onSelect: duplicate },
          { id: 'arch', label: 'Archive', onSelect: archive },
        ]}
      />,
    )
    const trigger = screen.getByRole('button', { name: 'Actions' })
    trigger.focus()
    await user.keyboard('{Enter}')

    const menu = await screen.findByRole('menu')
    expect(menu).toHaveAttribute('aria-label', 'Draft actions')
    await expectNoA11yViolations()

    // Opening via keyboard highlights the first item; ArrowDown moves to the second.
    await user.keyboard('{ArrowDown}')
    await user.keyboard('{Enter}')

    expect(archive).toHaveBeenCalledOnce()
    expect(duplicate).not.toHaveBeenCalled()
    await waitFor(() => expect(screen.queryByRole('menu')).not.toBeInTheDocument())
    expect(trigger).toHaveFocus()
  })

  it('closes on Escape without activating an item and restores focus', async () => {
    const onSelect = vi.fn<() => void>()
    const { user } = renderWithProviders(
      <Menu
        label="Draft actions"
        trigger={<Button>Actions</Button>}
        items={[{ id: 'dup', label: 'Duplicate', onSelect }]}
      />,
    )
    const trigger = screen.getByRole('button', { name: 'Actions' })
    trigger.focus()
    await user.keyboard('{Enter}')
    await screen.findByRole('menu')

    await user.keyboard('{Escape}')
    await waitFor(() => expect(screen.queryByRole('menu')).not.toBeInTheDocument())
    expect(onSelect).not.toHaveBeenCalled()
    expect(trigger).toHaveFocus()
  })
})

describe('Select keyboard operation', () => {
  it('exposes an accessible name and picks an option with the keyboard', async () => {
    function Harness() {
      const [value, setValue] = useState<string | undefined>(undefined)
      return (
        <Select
          label="Language"
          placeholder="Choose"
          value={value}
          onValueChange={setValue}
          options={[
            { value: 'en', label: 'English' },
            { value: 'bn', label: 'Bangla' },
          ]}
        />
      )
    }
    const { user } = renderWithProviders(<Harness />)
    const trigger = screen.getByRole('combobox', { name: 'Language' })

    trigger.focus()
    await user.keyboard('{Enter}')
    await screen.findByRole('listbox')
    await user.keyboard('{ArrowDown}{ArrowDown}{Enter}')

    await waitFor(() => expect(trigger).toHaveTextContent('Bangla'))
    expect(trigger).toHaveFocus()
  })
})

describe('Tooltip keyboard and assistive-technology exposure', () => {
  it('reveals its hint when the trigger receives keyboard focus and describes the control', async () => {
    const { user } = renderWithProviders(
      <Tooltip content="Only published brands can post.">
        <Button>Publish</Button>
      </Tooltip>,
    )
    await user.tab()
    const trigger = screen.getByRole('button', { name: 'Publish' })
    expect(trigger).toHaveFocus()

    const tooltip = await screen.findByRole('tooltip')
    expect(tooltip).toHaveTextContent('Only published brands can post.')
    expect(trigger).toHaveAttribute('aria-describedby')

    await user.keyboard('{Escape}')
    await waitFor(() => expect(screen.queryByRole('tooltip')).not.toBeInTheDocument())
  })
})

describe('Toast keyboard operation', () => {
  it('announces a notification and can be dismissed from the keyboard', async () => {
    function Harness() {
      const { notify } = useToast()
      return <Button onClick={() => notify({ title: 'Draft saved' })}>Save</Button>
    }
    const { user } = renderWithProviders(<Harness />)
    await user.click(screen.getByRole('button', { name: 'Save' }))
    expect(await screen.findByText('Draft saved')).toBeInTheDocument()

    const dismiss = screen.getByRole('button', { name: 'Dismiss' })
    dismiss.focus()
    expect(dismiss).toHaveFocus()
    await user.keyboard('{Enter}')
    await waitFor(() => expect(screen.queryByText('Draft saved')).not.toBeInTheDocument())
  })
})
