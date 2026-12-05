import { render, screen, fireEvent, waitFor } from '@testing-library/react';
import { MemoryRouter } from 'react-router-dom';
import { AuthPage, schemas } from '../../src/AuthPages';
import { api } from '../../src/api';
import { ThemeButton } from '../../src/forms';
import { safePath } from '../../src/auth';
afterEach(() => jest.restoreAllMocks());
function login() {
  jest.spyOn(api, 'get').mockResolvedValue({ data: { providers: [] } });
  return render(
    <MemoryRouter>
      <AuthPage mode="login" />
    </MemoryRouter>,
  );
}
test('login contains the two credentials, remember me and recovery', async () => {
  login();
  await waitFor(() => expect(api.get).toHaveBeenCalled());
  expect(screen.getByLabelText('Email')).toBeVisible();
  const pass = screen.getByLabelText('Password', { exact: true });
  expect(pass).toHaveAttribute('type', 'password');
  fireEvent.click(screen.getByRole('button', { name: 'Show password' }));
  expect(pass).toHaveAttribute('type', 'text');
  expect(
    screen.getByRole('link', { name: 'Forgot password?' }),
  ).toHaveAttribute('href', '/forgot');
  fireEvent.click(screen.getByRole('checkbox'));
  expect(screen.getByRole('checkbox')).toBeChecked();
});
test('invalid credentials show field errors before a request', async () => {
  const post = jest.spyOn(api, 'post');
  login();
  fireEvent.click(screen.getByRole('button', { name: 'Sign in' }));
  await screen.findByText('Enter a valid email address.');
  expect(post).not.toHaveBeenCalled();
});
test('backend errors remain visible', async () => {
  jest
    .spyOn(api, 'post')
    .mockRejectedValue({
      isAxiosError: true,
      response: {
        status: 401,
        data: { message: 'Email or password is incorrect.' },
      },
    });
  login();
  fireEvent.change(screen.getByLabelText('Email'), {
    target: { value: 'a@example.org' },
  });
  fireEvent.change(screen.getByLabelText('Password', { exact: true }), {
    target: { value: 'incorrect' },
  });
  fireEvent.click(screen.getByRole('button', { name: 'Sign in' }));
  await screen.findByRole('alert');
  expect(screen.getByRole('alert')).toHaveTextContent(
    'Email or password is incorrect.',
  );
});
test('password confirmation and byte length are validated', () => {
  const form = {
    name: 'Lee',
    email: 'lee@example.org',
    password: 'One-good!6-phrase',
    password_confirmation: 'mismatch',
  };
  expect(schemas.register.safeParse(form).success).toBe(false);
  expect(
    schemas.register.safeParse({
      ...form,
      password_confirmation: form.password,
    }).success,
  ).toBe(true);
  const long = 'Ax7!' + '🍇'.repeat(20);
  expect(
    schemas.register.safeParse({
      ...form,
      password: long,
      password_confirmation: long,
    }).success,
  ).toBe(false);
});
test('six digits including a leading zero can be pasted', () => {
  expect(
    schemas.verify.safeParse({ email: 'a@example.org', code: '012345' })
      .success,
  ).toBe(true);
  expect(
    schemas.verify.safeParse({ email: 'a@example.org', code: '1234' }).success,
  ).toBe(false);
});
test('theme control persists the choice', () => {
  document.documentElement.dataset.theme = 'dark';
  render(<ThemeButton />);
  fireEvent.click(screen.getByRole('button', { name: 'Use light theme' }));
  expect(localStorage.getItem('sa-theme')).toBe('light');
});
test('return paths stay in the account section', () => {
  expect(safePath('/account/profile')).toBe('/account/profile');
  expect(safePath('//example.org')).toBe('/account');
});
