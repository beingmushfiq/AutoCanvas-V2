import axe from 'axe-core'
import { expect } from 'vitest'

/**
 * Asserts no axe violations. Colour contrast is excluded because jsdom has no layout or
 * computed colours; contrast is covered by token review and browser checks.
 */
export async function expectNoA11yViolations(
  container: Element = document.body,
  { scope = 'component' }: { scope?: 'component' | 'page' } = {},
) {
  const results = await axe.run(container, {
    rules: {
      'color-contrast': { enabled: false },
      // Isolated components render without page landmarks; full pages keep this rule.
      region: { enabled: scope === 'page' },
    },
  })
  const summary = results.violations.map(
    (violation) =>
      `${violation.id}: ${violation.help} (${violation.nodes.map((node) => node.target.join(' ')).join(', ')})`,
  )
  expect(summary).toEqual([])
}
