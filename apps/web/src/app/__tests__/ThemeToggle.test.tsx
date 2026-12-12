import { screen } from '@testing-library/react'
import { act } from 'react'
import { describe, expect, it } from 'vitest'
import { renderWithProviders } from '../../test/render.tsx'
import { setMedia } from '../../test/setup.ts'
import { ThemeToggle } from '../theme/ThemeToggle.tsx'

describe('theme toggle', () => {
  it('defaults to System and follows the OS preference', () => {
    setMedia({ dark: true })
    renderWithProviders(<ThemeToggle />)
    expect(screen.getByRole('radio', { name: 'System' })).toBeChecked()
    expect(document.documentElement.dataset.theme).toBe('dark')
    act(() => setMedia({ dark: false }))
    expect(document.documentElement.dataset.theme).toBe('light')
  })

  it('lets an explicit choice override the OS and persists it', async () => {
    setMedia({ dark: false })
    const { user } = renderWithProviders(<ThemeToggle />)
    await user.click(screen.getByRole('radio', { name: 'Dark' }))
    expect(document.documentElement.dataset.theme).toBe('dark')
    expect(window.localStorage.getItem('autocanvas.theme')).toBe('dark')
    act(() => setMedia({ dark: false }))
    expect(document.documentElement.dataset.theme).toBe('dark')
  })

  it('is a labelled radio group operable with arrow keys', async () => {
    const { user } = renderWithProviders(<ThemeToggle />)
    expect(screen.getByRole('group', { name: 'Theme' })).toBeInTheDocument()
    await user.click(screen.getByRole('radio', { name: 'System' }))
    await user.keyboard('{ArrowRight}')
    expect(screen.getByRole('radio', { name: 'Light' })).toBeChecked()
  })

  it('restores a saved preference', () => {
    window.localStorage.setItem('autocanvas.theme', 'light')
    setMedia({ dark: true })
    renderWithProviders(<ThemeToggle />)
    expect(screen.getByRole('radio', { name: 'Light' })).toBeChecked()
    expect(document.documentElement.dataset.theme).toBe('light')
  })
})
