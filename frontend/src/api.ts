import axios from 'axios';
export interface User {
  name: string;
  email: string;
  verified: boolean;
  joined: string;
  version: number;
  theme: string;
  has_avatar: boolean;
  admin: boolean;
}
export const api = axios.create({
  baseURL: '/api/v1',
  withCredentials: true,
  timeout: 15000,
  headers: { Accept: 'application/json', 'X-SecureAuth': '1' },
});
let token = '',
  inFlight: Promise<User> | undefined;
let onChange: (u: User | null) => void = () => {};
export function watch(fn: typeof onChange) {
  onChange = fn;
  return () => {
    onChange = () => {};
  };
}
export function accept(data: { access_token: string; user: User }) {
  token = data.access_token;
  onChange(data.user);
  return data.user;
}
export function clear() {
  token = '';
  onChange(null);
}
export function message(err: unknown) {
  if (axios.isAxiosError(err)) {
    const d = err.response?.data;
    return String(
      d?.errors
        ? Object.values(d.errors).flat()[0]
        : d?.message || 'Could not reach the server. Try again.',
    );
  }
  return 'Something went wrong. Please try again.';
}
export function refresh(): Promise<User> {
  if (inFlight) return inFlight;
  const run = async () => {
    try {
      return accept((await api.post('/auth/refresh')).data);
    } catch (e) {
      if (axios.isAxiosError(e) && e.response?.status === 401) clear();
      throw e;
    }
  };
  inFlight = (async () =>
    await (navigator.locks
      ? navigator.locks.request('secureauth.refresh', run)
      : run()))().finally(() => {
    inFlight = undefined;
  });
  return inFlight;
}
api.interceptors.request.use((c) => {
  if (token) c.headers.Authorization = 'Bearer ' + token;
  return c;
});
api.interceptors.response.use(
  (r) => r,
  async (e) => {
    const c = e.config;
    if (
      !c ||
      e.response?.status !== 401 ||
      c._retried ||
      !c.headers?.Authorization ||
      /^\/auth\/(login|register|refresh|verify|forgot|reset|resend)/.test(c.url)
    )
      throw e;
    c._retried = true;
    if (c.headers.Authorization === 'Bearer ' + token) await refresh();
    return api(c);
  },
);
