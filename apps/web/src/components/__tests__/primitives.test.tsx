import { screen, waitFor } from '@testing-library/react'
import { useState } from 'react'
import { describe, expect, it, vi } from 'vitest'
import { expectNoA11yViolations } from '../../test/axe.ts'
import { renderWithProviders } from '../../test/render.tsx'
import { ErrorState } from '../states/ErrorState.tsx'
import { LoadingState } from '../states/LoadingState.tsx'
import { Button } from '../ui/Button.tsx'
import { Dialog } from '../ui/Dialog.tsx'
import { IconButton } from '../ui/IconButton.tsx'
import { Menu } from '../ui/Menu.tsx'
import { Select } from '../ui/Select.tsx'
import { Tabs } from '../ui/Tabs.tsx'
import { TextField } from '../ui/TextField.tsx'
import { useToast } from '../ui/Toast.tsx'

describe('Button', () => {
  it('runs onClick when available', async () => {
    const onClick = vi.fn<() => void>()
    const { user } = renderWithProviders(<Button onClick={onClick}>Save</Button>)
    await user.click(screen.getByRole('button', { name: 'Save' }))
    expect(onClick).toHaveBeenCalledOnce()
  })

  it('stays focusable but inert when unavailable, with the reason as its description', async () => {
    const onClick = vi.fn<() => void>()
    const { user } = renderWithProviders(
      <Button onClick={onClick} unavailableReason="Connect an account first.">
        Publish
      </Button>,
    )
    const button = screen.getByRole('button', { name: 'Publish' })
    await user.tab()
    expect(button).toHaveFocus()
    expect(button).toHaveAccessibleDescription('Connect an account first.')
    await user.click(button)
    await user.keyboard('{Enter}')
    expect(onClick).not.toHaveBeenCalled()
  })

  it('is busy and inert while loading', async () => {
    const onClick = vi.fn<() => void>()
    const { user } = renderWithProviders(
      <Button loading onClick={onClick}>
        Save
      </Button>,
    )
    const button = screen.getByRole('button', { name: 'Save' })
    expect(button).toHaveAttribute('aria-busy', 'true')
    await user.click(button)
    expect(onClick).not.toHaveBeenCalled()
  })

  it('requires an accessible name on icon buttons', () => {
    renderWithProviders(<IconButton label="Refresh" icon={<span aria-hidden>↻</span>} />)
    expect(screen.getByRole('button', { name: 'Refresh' })).toBeInTheDocument()
  })
})

describe('TextField', () => {
  it('connects label, hint and error for assistive technology', async () => {
    renderWithProviders(
      <TextField label="Brand name" hint="Shown to your team." error="Required" required />,
    )
    const input = screen.getByRole('textbox', { name: /Brand name/ })
    expect(input).toBeRequired()
    expect(input).toHaveAttribute('aria-invalid', 'true')
    expect(input).toHaveAccessibleDescription('Shown to your team. Required')
    await expectNoA11yViolations()
  })
})

describe('Dialog', () => {
  it('moves focus inside, closes on Escape and restores focus to the trigger', async () => {
    const { user } = renderWithProviders(
      <Dialog
        title="Delete draft"
        description="This cannot be undone."
        trigger={<Button>Open</Button>}
      >
        <TextField label="Reason" />
      </Dialog>,
    )
    const trigger = screen.getByRole('button', { name: 'Open' })
    await user.click(trigger)
    const dialog = await screen.findByRole('dialog', { name: 'Delete draft' })
    expect(dialog).toHaveAccessibleDescription('This cannot be undone.')
    // Focus lands on the first field, not the Close button (which comes last in DOM order).
    expect(screen.getByRole('textbox', { name: 'Reason' })).toHaveFocus()
    await expectNoA11yViolations()
    await user.keyboard('{Escape}')
    expect(screen.queryByRole('dialog')).not.toBeInTheDocument()
    expect(trigger).toHaveFocus()
  })
})

describe('Tabs', () => {
  it('moves between tabs with arrow keys', async () => {
    const { user } = renderWithProviders(
      <Tabs
        label="Brand sections"
        tabs={[
          { value: 'identity', label: 'Identity', content: <p>Identity panel</p> },
          { value: 'voice', label: 'Voice', content: <p>Voice panel</p> },
        ]}
      />,
    )
    await user.click(screen.getByRole('tab', { name: 'Identity' }))
    await user.keyboard('{ArrowRight}')
    expect(screen.getByRole('tab', { name: 'Voice' })).toHaveAttribute('aria-selected', 'true')
    expect(screen.getByText('Voice panel')).toBeVisible()
  })
})

describe('Select and Menu', () => {
  it('selects an option from a labelled select', async () => {
    function Harness() {
      const [value, setValue] = useState('en')
      return (
        <Select
          label="Language"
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
    await user.click(trigger)
    await user.click(await screen.findByRole('option', { name: 'Bangla' }))
    expect(trigger).toHaveTextContent('Bangla')
  })

  it('runs a menu item', async () => {
    const onSelect = vi.fn<() => void>()
    const { user } = renderWithProviders(
      <Menu
        label="Draft actions"
        trigger={<Button>Actions</Button>}
        items={[{ id: 'dup', label: 'Duplicate', onSelect }]}
      />,
    )
    await user.click(screen.getByRole('button', { name: 'Actions' }))
    await user.click(await screen.findByRole('menuitem', { name: 'Duplicate' }))
    expect(onSelect).toHaveBeenCalledOnce()
  })
})

describe('Toast', () => {
  it('announces a notification that can be dismissed', async () => {
    function Harness() {
      const { notify } = useToast()
      return <Button onClick={() => notify({ title: 'Draft saved' })}>Save</Button>
    }
    const { user } = renderWithProviders(<Harness />)
    await user.click(screen.getByRole('button', { name: 'Save' }))
    expect(await screen.findByText('Draft saved')).toBeInTheDocument()
    await user.click(screen.getByRole('button', { name: 'Dismiss' }))
    await waitFor(() => expect(screen.queryByText('Draft saved')).not.toBeInTheDocument())
  })
})

describe('States', () => {
  it('announces loading politely', () => {
    renderWithProviders(<LoadingState />)
    expect(screen.getByRole('status')).toHaveTextContent('Loading…')
  })

  it('shows the request reference and a retry action on errors', async () => {
    const onRetry = vi.fn<() => void>()
    const { user } = renderWithProviders(<ErrorState requestId="req_01abc" onRetry={onRetry} />)
    expect(screen.getByRole('alert')).toHaveTextContent('Reference: req_01abc')
    await user.click(screen.getByRole('button', { name: 'Try again' }))
    expect(onRetry).toHaveBeenCalledOnce()
  })
})
