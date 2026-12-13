import { fireEvent, screen, waitFor, within } from '@testing-library/react'
import { describe, expect, it, vi } from 'vitest'
import { expectNoA11yViolations } from '../../test/axe.ts'
import { fixtures, mockApi, VIEWER_PERMISSIONS } from '../../test/mockApi.ts'
import { jsonResponse, renderApp } from '../../test/render.tsx'

vi.mock('../../lib/uploadFile.ts', () => ({
  uploadFile: vi.fn<
    (
      url: string,
      file: Blob,
      headers: Record<string, string>,
      onProgress?: (f: number) => void,
    ) => Promise<void>
  >(
    async (
      _url: string,
      _file: Blob,
      _headers: Record<string, string>,
      onProgress?: (f: number) => void,
    ) => {
      onProgress?.(1)
    },
  ),
}))

const ws = fixtures.workspace().id

describe('brands', () => {
  it('invites an empty workspace to add a brand and creates one', async () => {
    const created = fixtures.brand({ id: 'b-new', name: 'Lotus Tea' })
    const api = mockApi({
      'POST /workspaces/:id/brands': { status: 201, body: { data: created } },
      'GET /workspaces/:id/brands/:b': { body: { data: created } },
    })
    const { user, router } = renderApp('/brands')

    expect(await screen.findByText('No brands yet')).toBeInTheDocument()
    await user.click(screen.getAllByRole('button', { name: 'Add brand' })[0]!)
    const dialog = await screen.findByRole('dialog', { name: 'Add a brand' })
    await user.type(within(dialog).getByLabelText('Brand name'), 'Lotus Tea')
    await user.click(within(dialog).getByRole('button', { name: 'Add brand' }))

    await waitFor(() => expect(router.state.location.pathname).toBe('/brands/b-new'))
    expect(api.calls.find((c) => c.route === `POST /workspaces/${ws}/brands`)?.body).toEqual({
      name: 'Lotus Tea',
    })
    expect(window.localStorage.getItem(`autocanvas.brand.${ws}`)).toBe('b-new')
  })

  it('saves the profile draft with its revision and reports conflicts', async () => {
    const brand = fixtures.brand({ draft_profile: fixtures.profileVersion({ revision: 3 }) })
    let saves = 0
    const api = mockApi({
      'GET /workspaces/:id/brands/:b': { body: { data: brand } },
      'PUT /workspaces/:id/brands/:b/profile/draft': () => {
        saves++
        return saves === 1
          ? jsonResponse(200, { data: fixtures.profileVersion({ revision: 4 }) })
          : jsonResponse(409, {
              error: {
                code: 'brand.draft_conflict',
                message: 'x',
                details: { current_revision: 5 },
                request_id: 'r',
              },
            })
      },
    })
    const { user } = renderApp('/brands/b-1')

    await user.type(await screen.findByLabelText('Positioning'), 'Ethical coffee for busy people')
    await user.click(screen.getByRole('button', { name: 'Save draft' }))
    await waitFor(() => expect(saves).toBe(1))
    const body = api.calls.find((c) => c.route.endsWith('/profile/draft'))?.body as {
      revision: number
      profile: { positioning: string }
    }
    expect(body.revision).toBe(3)
    expect(body.profile.positioning).toBe('Ethical coffee for busy people')

    await user.type(screen.getByLabelText('Mission'), 'Better mornings')
    await user.click(screen.getByRole('button', { name: 'Save draft' }))
    expect(await screen.findByText(/Someone else changed this draft/)).toBeInTheDocument()
  })

  it('explains why approval is blocked while facts are unconfirmed', async () => {
    const brand = fixtures.brand({
      draft_profile: fixtures.profileVersion({ unconfirmed_facts: 2 }),
    })
    mockApi({ 'GET /workspaces/:id/brands/:b': { body: { data: brand } } })
    renderApp('/brands/b-1')

    const approve = await screen.findByRole('button', { name: 'Approve profile' })
    expect(approve).toHaveAttribute('aria-disabled', 'true')
    expect(approve).toHaveAccessibleDescription('Confirm or remove 2 unconfirmed fact(s) first.')
    expect(screen.getByText(/2 fact\(s\) came from an outside source/)).toBeInTheDocument()
  })

  it('adds repeatable rows such as product claims', async () => {
    const api = mockApi({
      'GET /workspaces/:id/brands/:b': { body: { data: fixtures.brand() } },
      'PUT /workspaces/:id/brands/:b/profile/draft': {
        body: { data: fixtures.profileVersion({ revision: 2 }) },
      },
    })
    const { user } = renderApp('/brands/b-1')

    await user.click(await screen.findByRole('button', { name: 'Add product or service' }))
    const product = screen.getByRole('group', { name: 'Product 1' })
    await user.type(within(product).getByLabelText('Name'), 'Cold brew')
    await user.click(within(product).getByRole('button', { name: 'Add claim' }))
    await user.type(within(product).getByLabelText('Claim'), 'Hand roasted')
    await user.click(screen.getByRole('button', { name: 'Save draft' }))

    await waitFor(() => {
      const body = api.calls.find((c) => c.route.endsWith('/profile/draft'))?.body as
        { profile: { products: unknown[] } } | undefined
      expect(body?.profile.products).toEqual([
        {
          name: 'Cold brew',
          description: '',
          url: null,
          claims: [
            {
              text: 'Hand roasted',
              evidence: null,
              source: 'manual',
              source_url: null,
              confirmed: true,
            },
          ],
        },
      ])
    })
  })

  it('is read-only for viewers', async () => {
    const viewer = fixtures.workspace({ roles: ['viewer'], permissions: VIEWER_PERMISSIONS })
    mockApi({
      'GET /workspaces': { body: { data: [viewer] } },
      'GET /workspaces/:id/brands': { body: { data: [fixtures.brand()] } },
      'GET /workspaces/:id/brands/:b': { body: { data: fixtures.brand() } },
    })
    const { user } = renderApp('/brands')

    await user.click(await screen.findByRole('link', { name: /Northwind Coffee/ }))
    expect(
      await screen.findByText('You can view this profile but not edit it.'),
    ).toBeInTheDocument()
    expect(screen.getByLabelText('Positioning')).toBeDisabled()
    expect(screen.queryByRole('button', { name: 'Save draft' })).not.toBeInTheDocument()
  })

  it('switches the active brand from the top bar, per workspace', async () => {
    mockApi({
      'GET /workspaces/:id/brands': {
        body: { data: [fixtures.brand(), fixtures.brand({ id: 'b-2', name: 'Lotus Tea' })] },
      },
      'GET /workspaces/:id/media': {
        body: {
          data: [],
          meta: {
            next_cursor: null,
            prev_cursor: null,
            per_page: 30,
            usage_bytes: 0,
            quota_bytes: 5368709120,
          },
        },
      },
    })
    const { user } = renderApp('/library')

    await user.click(await screen.findByRole('button', { name: 'Brand: All brands' }))
    await user.click(await screen.findByRole('menuitemradio', { name: 'Lotus Tea' }))
    expect(await screen.findByRole('button', { name: 'Brand: Lotus Tea' })).toBeInTheDocument()
    expect(screen.getByText(/Images for Lotus Tea/)).toBeInTheDocument()
    expect(window.localStorage.getItem(`autocanvas.brand.${ws}`)).toBe('b-2')
  })

  it('has no detectable accessibility violations on the profile editor', async () => {
    mockApi({ 'GET /workspaces/:id/brands/:b': { body: { data: fixtures.brand() } } })
    renderApp('/brands/b-1')
    await screen.findByLabelText('Positioning')
    await expectNoA11yViolations(document.body, { scope: 'page' })
  }, 30_000)
})

describe('media library', () => {
  const emptyList = {
    body: {
      data: [],
      meta: {
        next_cursor: null,
        prev_cursor: null,
        per_page: 30,
        usage_bytes: 0,
        quota_bytes: 5368709120,
      },
    },
  }

  it('uploads directly to storage, then asks the API to check the file', async () => {
    const pending = fixtures.media({
      id: 'm-9',
      status: 'pending',
      urls: { original: null, thumbnail: null, expires_at: null },
    })
    const api = mockApi({
      'GET /workspaces/:id/media': emptyList,
      'POST /workspaces/:id/media/uploads': {
        status: 201,
        body: {
          data: pending,
          upload: {
            method: 'PUT',
            url: 'https://storage.test/put',
            headers: { 'Content-Type': 'image/png' },
            expires_at: '2026-12-13T10:00:00Z',
          },
        },
      },
      'POST /workspaces/:id/media/:m/complete': {
        status: 202,
        body: { data: { ...pending, status: 'processing' } },
      },
    })
    const { uploadFile } = await import('../../lib/uploadFile.ts')
    renderApp('/library')

    const input = await screen.findByLabelText('Upload images', { selector: 'input' })
    fireEvent.change(input, {
      target: { files: [new File(['png-bytes'], 'beans.png', { type: 'image/png' })] },
    })

    expect(await screen.findByText('Uploaded, checking file')).toBeInTheDocument()
    expect(api.calls.find((c) => c.route === `POST /workspaces/${ws}/media/uploads`)?.body).toEqual(
      { filename: 'beans.png', content_type: 'image/png', size_bytes: 9 },
    )
    expect(uploadFile).toHaveBeenCalledWith(
      'https://storage.test/put',
      expect.any(File),
      { 'Content-Type': 'image/png' },
      expect.any(Function),
    )
    expect(api.calls.some((c) => c.route === `POST /workspaces/${ws}/media/m-9/complete`)).toBe(
      true,
    )
  })

  it('refuses disallowed file types without contacting the API', async () => {
    const api = mockApi({ 'GET /workspaces/:id/media': emptyList })
    renderApp('/library')

    const input = await screen.findByLabelText('Upload images', { selector: 'input' })
    fireEvent.change(input, {
      target: { files: [new File(['<svg/>'], 'logo.svg', { type: 'image/svg+xml' })] },
    })

    expect(await screen.findByText('Not an allowed file type')).toBeInTheDocument()
    expect(api.calls.some((c) => c.route.endsWith('/media/uploads'))).toBe(false)
  })

  it('shows why a file was rejected', async () => {
    mockApi({
      'GET /workspaces/:id/media': {
        body: {
          ...emptyList.body,
          data: [
            fixtures.media({
              status: 'rejected',
              failure_reason: 'file_type_not_allowed',
              urls: { original: null, thumbnail: null, expires_at: null },
            }),
          ],
        },
      },
    })
    renderApp('/library')
    expect(await screen.findByText('Not an allowed image type')).toBeInTheDocument()
  })

  it('edits alt text and deletes after confirmation', async () => {
    const asset = fixtures.media()
    const api = mockApi({
      'GET /workspaces/:id/media': { body: { ...emptyList.body, data: [asset] } },
      'PATCH /workspaces/:id/media/:m': { body: { data: { ...asset, alt_text: 'Roasted beans' } } },
      'DELETE /workspaces/:id/media/:m': { status: 204 },
    })
    const { user } = renderApp('/library')

    await user.click(await screen.findByRole('button', { name: /photo.png/ }))
    const drawer = await screen.findByRole('dialog', { name: 'photo.png' })
    await user.type(within(drawer).getByLabelText('Alt text'), 'Roasted beans')
    await user.click(within(drawer).getByRole('button', { name: 'Save changes' }))
    await waitFor(() =>
      expect(api.calls.find((c) => c.route === `PATCH /workspaces/${ws}/media/m-1`)?.body).toEqual({
        alt_text: 'Roasted beans',
        rights_status: 'owned',
        brand_id: null,
      }),
    )

    await user.click(within(drawer).getByRole('button', { name: 'Delete image' }))
    expect(within(drawer).getByText(/Delete this image\?/)).toBeInTheDocument()
    await user.click(within(drawer).getByRole('button', { name: 'Delete image' }))
    await waitFor(() =>
      expect(api.calls.some((c) => c.route === `DELETE /workspaces/${ws}/media/m-1`)).toBe(true),
    )
  })
})

describe('home', () => {
  it('links the Add brand quick action for people who can manage brands', async () => {
    mockApi()
    renderApp('/home')
    expect(await screen.findByRole('link', { name: 'Add brand' })).toHaveAttribute(
      'href',
      '/brands?create=1',
    )
  })
})
