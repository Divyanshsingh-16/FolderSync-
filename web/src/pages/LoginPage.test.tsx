import { describe, expect, it, vi } from 'vitest'
import { fireEvent, render, screen, waitFor } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { LoginPage } from './LoginPage'

const login = vi.fn()

vi.mock('../context/AuthContext', () => ({
  useAuth: () => ({ user: null, login }),
}))

describe('LoginPage', () => {
  it('renders sign-in, registration and password reset actions', () => {
    render(<MemoryRouter><LoginPage /></MemoryRouter>)

    expect(screen.getByRole('heading', { name: /sign in/i })).toBeTruthy()
    expect(screen.getByRole('link', { name: /create an account/i })).toBeTruthy()
    expect(screen.getByRole('link', { name: /forgot password/i })).toBeTruthy()
  })

  it('submits credentials through the auth context', async () => {
    login.mockResolvedValue(undefined)
    render(<MemoryRouter><LoginPage /></MemoryRouter>)

    fireEvent.change(screen.getByLabelText('Email'), { target: { value: 'user@example.test' } })
    fireEvent.change(screen.getByLabelText('Password'), { target: { value: 'StrongPass123' } })
    fireEvent.click(screen.getByRole('button', { name: /sign in/i }))

    await waitFor(() => expect(login).toHaveBeenCalledWith('user@example.test', 'StrongPass123'))
  })
})
