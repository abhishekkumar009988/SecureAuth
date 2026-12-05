import { render, screen } from '@testing-library/react';
import { MemoryRouter, Route, Routes } from 'react-router-dom';
import { api, refresh, clear } from '../../src/api';
import { AuthProvider, Guard } from '../../src/auth';

const user = {
  name: 'Test Member',
  email: 'test@example.org',
  version: 1,
  theme: 'system',
  has_avatar: false,
  admin: false,
  verified: true,
  joined: '',
};
afterEach(() => {
  jest.restoreAllMocks();
  clear();
});
test('overlapping refreshes share one request', async () => {
  let finish: (value: unknown) => void = () => {};
  const post = jest.spyOn(api, 'post').mockImplementation(
    () =>
      new Promise((resolve) => {
        finish = resolve;
      }),
  );
  const a = refresh(),
    b = refresh();
  expect(a).toBe(b);
  expect(post).toHaveBeenCalledTimes(1);
  finish({ data: { access_token: 'test-only', user } });
  expect(await a).toEqual(user);
});
test('protected page redirects a signed-out visitor', async () => {
  jest
    .spyOn(api, 'post')
    .mockRejectedValue({ isAxiosError: true, response: { status: 401 } });
  render(
    <MemoryRouter initialEntries={['/account']}>
      <AuthProvider>
        <Routes>
          <Route path="/account" element={<Guard>Private account</Guard>} />
          <Route path="/login" element={<h1>Sign in</h1>} />
        </Routes>
      </AuthProvider>
    </MemoryRouter>,
  );
  await screen.findByRole('heading', { name: 'Sign in' });
  expect(screen.queryByText('Private account')).toBeNull();
});
test('a network outage shows a retry action on a protected route', async () => {
  jest.spyOn(api, 'post').mockRejectedValue({ isAxiosError: true });
  render(
    <MemoryRouter>
      <AuthProvider>
        <Guard>Private account</Guard>
      </AuthProvider>
    </MemoryRouter>,
  );
  await screen.findByRole('button', { name: 'Try again' });
  expect(screen.queryByText('Private account')).toBeNull();
});
