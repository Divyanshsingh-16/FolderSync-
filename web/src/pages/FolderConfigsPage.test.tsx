import { describe, expect, it, vi } from 'vitest'
import { render, screen } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { FolderConfigsPage } from './FolderConfigsPage'

vi.mock('../hooks/useApi', () => ({
  useApi: () => ({
    data: [{
      uuid: 'folder-12345',
      name: 'Accounts',
      path: 'C:\\Data\\Accounts',
      mode: 'backup',
      include_rules: [],
      exclude_rules: [],
      extension_filters: [],
      conflict_policy: 'fail',
      enabled: true,
      cron_expression: null,
      timezone: 'UTC',
      next_run_at: null,
      last_run_at: null,
      device_uuid: null,
    }],
    loading: false,
    error: null,
    reload: vi.fn(),
  }),
}))

describe('FolderConfigsPage', () => {
  it('shows the readable folder path instead of the UUID', () => {
    render(<MemoryRouter><FolderConfigsPage /></MemoryRouter>)

    expect(screen.getByText('C:\\Data\\Accounts')).toBeTruthy()
    expect(screen.queryByText('folder-1234')).toBeNull()
  })
})
