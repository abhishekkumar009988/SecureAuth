import {
  createContext,
  useContext,
  useEffect,
  useState,
  type ReactNode,
} from 'react';
import axios from 'axios';
import { Navigate, useLocation } from 'react-router-dom';
import { api, clear, refresh, watch, type User } from './api';
type State = {
  user: User | null;
  setUser: (u: User | null) => void;
  status: 'loading' | 'ready' | 'offline';
  restore: () => void;
  signOut: (all?: boolean) => Promise<void>;
};
const Context = createContext<State | null>(null);
export function AuthProvider({ children }: { children: ReactNode }) {
  const [user, setUser] = useState<User | null>(null),
    [status, setStatus] = useState<State['status']>('loading');
  function restore() {
    setStatus('loading');
    refresh()
      .then(() => setStatus('ready'))
      .catch((e) =>
        setStatus(
          axios.isAxiosError(e) && e.response?.status === 401
            ? 'ready'
            : 'offline',
        ),
      );
  }
  useEffect(() => {
    const stop = watch(setUser);
    restore();
    const changed = (e: StorageEvent) => {
      if (e.key === 'sa-session') restore();
    };
    window.addEventListener('storage', changed);
    return () => {
      stop();
      window.removeEventListener('storage', changed);
    };
  }, []);
  async function signOut(all = false) {
    await api.post(all ? '/auth/logout-all' : '/auth/logout');
    clear();
    localStorage.setItem('sa-session', String(Date.now()));
  }
  return (
    <Context.Provider value={{ user, setUser, status, restore, signOut }}>
      {children}
    </Context.Provider>
  );
}
export function useAuth() {
  const value = useContext(Context);
  if (!value) throw Error('Missing auth context');
  return value;
}
export function Guard({
  children,
  guest = false,
}: {
  children: ReactNode;
  guest?: boolean;
}) {
  const { user, status, restore } = useAuth(),
    loc = useLocation();
  if (status === 'loading')
    return (
      <main className="center">
        <span role="status">Loading…</span>
      </main>
    );
  if (!guest && status === 'offline' && !user)
    return (
      <main className="center">
        <h1>Connection lost</h1>
        <button onClick={restore}>Try again</button>
      </main>
    );
  if (!guest && !user)
    return <Navigate to="/login" state={{ from: loc.pathname }} replace />;
  if (guest && user) return <Navigate to={safePath(loc.state?.from)} replace />;
  return children;
}
export function safePath(value: unknown) {
  return typeof value === 'string' && /^\/account(?:\/[a-z-]+)?$/.test(value)
    ? value
    : '/account';
}
