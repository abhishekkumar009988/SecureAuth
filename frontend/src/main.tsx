import { lazy, Suspense, useEffect } from 'react';
import { createRoot } from 'react-dom/client';
import {
  BrowserRouter,
  Routes,
  Route,
  Link,
  Navigate,
  useLocation,
} from 'react-router-dom';
import { AuthProvider, Guard, useAuth } from './auth';
import { AuthPage, schemas } from './AuthPages';
import { Brand, ThemeButton, applyTheme } from './forms';
import Home from './Home';
import '@fontsource-variable/geist';
import './style.css';
const Account = lazy(() => import('./Account'));
applyTheme(localStorage.getItem('sa-theme') || 'dark');
function Header() {
  const home = useLocation().pathname === '/welcome',
    { user } = useAuth();
  return (
    <header className={'sitehead ' + (home ? 'homehead' : '')}>
      <div className="headinner">
        <Brand />
        {home && (
          <nav className="homenav" aria-label="Primary">
            <Link to="/welcome">Home</Link>
            {[
              ['how', 'How it works'],
              ['security', 'Security'],
              ['features', 'Features'],
            ].map(([id, s]) => (
              <a
                key={id}
                href={'#' + id}
                onClick={() => {
                  const el = document.getElementById(id) as HTMLDetailsElement;
                  if (el) el.open = true;
                }}
              >
                {s}
              </a>
            ))}
          </nav>
        )}
        <div className="headright">
          {home && (
            <Link className="navsign" to={user ? '/account' : '/login'}>
              {user ? 'My account' : 'Sign in'}
            </Link>
          )}
          <ThemeButton />
        </div>
      </div>
    </header>
  );
}
function App() {
  const { pathname } = useLocation();
  useEffect(() => {
    window.scrollTo(0, 0);
  }, [pathname]);
  return (
    <>
      <a href="#app-content" className="skip">
        Skip to content
      </a>
      <Header />
      <div id="app-content" key={pathname}>
        <Routes>
          <Route path="/" element={<Navigate to="/login" replace />} />
          <Route path="/welcome" element={<Home />} />
          {(Object.keys(schemas) as (keyof typeof schemas)[]).map((mode) => (
            <Route
              key={mode}
              path={'/' + mode}
              element={
                ['login', 'register', 'forgot'].includes(mode) ? (
                  <Guard guest>
                    <AuthPage mode={mode} />
                  </Guard>
                ) : (
                  <AuthPage mode={mode} />
                )
              }
            />
          ))}
          <Route
            path="/account/:section?"
            element={
              <Guard>
                <Suspense fallback={<main className="center">Loading…</main>}>
                  <Account />
                </Suspense>
              </Guard>
            }
          />
          <Route
            path="*"
            element={
              <main className="center">
                <h1>Page not found</h1>
                <Link to="/">Back to home</Link>
              </main>
            }
          />
        </Routes>
      </div>
    </>
  );
}
createRoot(document.getElementById('root')!).render(
  <BrowserRouter>
    <AuthProvider>
      <App />
    </AuthProvider>
  </BrowserRouter>,
);
