import { useEffect, useState, type FormEvent } from 'react';
import { Link, NavLink, useNavigate, useParams } from 'react-router-dom';
import {
  UserRound,
  Monitor,
  SlidersHorizontal,
  History,
  KeyRound,
  Link2,
  UsersRound,
  LogOut,
} from 'lucide-react';
import { api, message, type User } from './api';
import { useAuth } from './auth';
import { applyTheme, Field, Notice, Strength } from './forms';

type Row = {
  id: number | string;
  event?: string;
  created_at?: string;
  current?: boolean;
  device?: string;
  last_used_at?: string;
  name?: string;
  email?: string;
  role?: string;
  suspended?: boolean;
};
const menus = [
  ['', 'Overview', UserRound],
  ['profile', 'Profile', UserRound],
  ['security', 'Security', KeyRound],
  ['devices', 'Devices', Monitor],
  ['connections', 'Connected accounts', Link2],
  ['activity', 'Activity', History],
  ['preferences', 'Preferences', SlidersHorizontal],
] as const;
function date(value?: string) {
  return value
    ? new Intl.DateTimeFormat(undefined, {
        dateStyle: 'medium',
        timeStyle: 'short',
      }).format(
        new Date(
          /^\d{4}-\d\d-\d\d /.test(value)
            ? value.replace(' ', 'T') + 'Z'
            : value,
        ),
      )
    : '';
}
function device(ua = '') {
  return (
    (
      [
        /Edg\//,
        'Edge',
        /Firefox\//,
        'Firefox',
        /Chrome\//,
        'Chrome',
        /Safari\//,
        'Safari',
      ] as const
    ).reduce<string>(
      (name, x, i, a) =>
        name || (x instanceof RegExp && x.test(ua) ? String(a[i + 1]) : ''),
      '',
    ) || 'Browser'
  );
}
export default function Account() {
  const { section = '' } = useParams(),
    { user, setUser, signOut } = useAuth(),
    navigate = useNavigate();
  const u = user!;
  const [error, fail] = useState(''),
    [ok, success] = useState(''),
    [busy, working] = useState(false);
  const [rows, items] = useState<Row[]>([]),
    [page, paging] = useState(1),
    [last, pages] = useState(1),
    [seq, reload] = useState(0),
    [loading, fetching] = useState(true);
  const [stats, setStats] = useState<Record<string, number>>({}),
    [connections, setConnections] = useState<{
      connected: string[];
      available: string[];
    }>({ connected: [], available: [] });
  const [query, search] = useState(''),
    [pic, photo] = useState(''),
    [pw, password] = useState(''),
    [preview, setPreview] = useState<File | null>(null);
  const [nameDraft, setNameDraft] = useState(u.name);
  useEffect(() => setNameDraft(u.name), [u.name]);
  const dirty =
    section === 'profile' && (nameDraft !== u.name || preview !== null);
  useEffect(() => {
    if (!dirty) return;
    const unload = (event: BeforeUnloadEvent) => {
      event.preventDefault();
      event.returnValue = '';
    };
    const leave = (event: MouseEvent) => {
      const a =
        event.target instanceof Element
          ? event.target.closest('a[href]')
          : null;
      if (a && !confirm('Discard unsaved changes?')) {
        event.preventDefault();
        event.stopPropagation();
      }
    };
    window.addEventListener('beforeunload', unload);
    document.addEventListener('click', leave, true);
    return () => {
      window.removeEventListener('beforeunload', unload);
      document.removeEventListener('click', leave, true);
    };
  }, [dirty]);
  const isAdmin = section.startsWith('admin');
  const title =
    menus.find(([key]) => key === section)?.[1] ||
    {
      admin: 'Administration',
      'admin-users': 'Users',
      'admin-activity': 'Security activity',
    }[section];
  useEffect(() => {
    document.title = (title || 'Page not found') + ' · SecureAuth';
  }, [title]);
  useEffect(() => {
    let alive = true;
    let url = '';
    if (preview) {
      url = URL.createObjectURL(preview);
      photo(url);
    } else if (u.has_avatar) {
      api
        .get('/profile/avatar', { responseType: 'blob' })
        .then((r) => {
          if (alive) {
            url = URL.createObjectURL(r.data);
            photo(url);
          }
        })
        .catch(() => {});
    } else photo('');
    return () => {
      alive = false;
      if (url) URL.revokeObjectURL(url);
    };
  }, [preview, u.has_avatar, seq]);
  useEffect(() => {
    let active = true;
    const controller = new AbortController();
    const config = { signal: controller.signal, params: { page, q: query } };
    async function get() {
      fetching(true);
      fail('');
      try {
        if (section === 'connections') {
          const r = await api.get('/connections', config);
          if (active) setConnections(r.data);
        } else if (section === 'admin' && u.admin) {
          const r = await api.get('/admin/statistics', config);
          if (active) setStats(r.data);
        } else if (
          ['', 'devices', 'activity', 'admin-users', 'admin-activity'].includes(
            section,
          ) &&
          (!isAdmin || u.admin)
        ) {
          const path =
            section === 'devices'
              ? 'sessions'
              : section === 'admin-users'
                ? 'admin/users'
                : section === 'admin-activity'
                  ? 'admin/activity'
                  : 'activity';
          const r = await api.get('/' + path, config);
          if (active) {
            items(r.data.data);
            pages(r.data.last_page);
          }
        }
      } catch (e) {
        if (active) fail(message(e));
      } finally {
        if (active) fetching(false);
      }
    }
    get();
    return () => {
      active = false;
      controller.abort();
    };
  }, [section, page, seq, query, u.admin, isAdmin]);
  async function task(run: () => Promise<unknown>, notice = '') {
    working(true);
    fail('');
    success('');
    try {
      await run();
      success(notice);
      reload((v) => v + 1);
    } catch (e) {
      fail(message(e));
    } finally {
      working(false);
    }
  }
  function form(
    e: FormEvent<HTMLFormElement>,
    run: (values: Record<string, string>) => Promise<unknown>,
    notice = '',
  ) {
    e.preventDefault();
    const data = Object.fromEntries(new FormData(e.currentTarget)) as Record<
      string,
      string
    >;
    void task(() => run(data), notice);
  }
  async function leave(all = false) {
    await signOut(all);
    navigate('/login', { replace: true });
  }
  const avatar = pic ? (
    <img className="avatar" src={pic} alt="Profile photo" />
  ) : (
    <span className="avatar">
      {u.name
        .split(' ')
        .filter(Boolean)
        .slice(0, 2)
        .map((s) => s[0])
        .join('')
        .toUpperCase()}
    </span>
  );
  if (!title)
    return (
      <main className="center">
        <h1>Page not found</h1>
        <Link to="/account">Back to account</Link>
      </main>
    );
  if (isAdmin && !u.admin)
    return (
      <main className="center">
        <h1>Access denied</h1>
        <Link to="/account">Back to account</Link>
      </main>
    );
  return (
    <main className="account">
      <aside>
        <nav aria-label="Account">
          {menus.map(([path, label, Icon]) => (
            <NavLink key={path} end to={'/account' + (path ? '/' + path : '')}>
              <Icon size={17} />
              {label}
            </NavLink>
          ))}
          {u.admin && (
            <NavLink to="/account/admin">
              <UsersRound size={17} />
              Administration
            </NavLink>
          )}
        </nav>
        <button
          className="logout"
          disabled={busy}
          onClick={() => task(() => leave())}
        >
          <LogOut size={17} />
          Sign out
        </button>
      </aside>
      <section className="content">
        <h1>{title}</h1>
        <Notice text={error} error />
        <Notice text={ok} />
        {section === '' && (
          <>
            <div className="identity">
              {avatar}
              <div>
                <h2>{u.name}</h2>
                <p>{u.email}</p>
              </div>
            </div>
            <dl>
              <dt>Email status</dt>
              <dd>{u.verified ? 'Verified' : 'Pending'}</dd>
              <dt>Joined</dt>
              <dd>{date(u.joined)}</dd>
            </dl>
            <h2>Recent activity</h2>
          </>
        )}
        {section === 'profile' && (
          <>
            <div className="identity">
              {avatar}
              <label className="filepick">
                Choose photo
                <input
                  type="file"
                  accept=".jpg,.jpeg,.png,.webp"
                  onChange={(e) => setPreview(e.target.files?.[0] || null)}
                />
              </label>
              {preview && (
                <button
                  disabled={busy}
                  onClick={() =>
                    task(async () => {
                      const data = new FormData();
                      data.set('avatar', preview);
                      setUser(
                        (await api.post('/profile/avatar', data)).data.data,
                      );
                      setPreview(null);
                    }, 'Photo saved.')
                  }
                >
                  Save photo
                </button>
              )}
              {u.has_avatar && (
                <button
                  disabled={busy}
                  onClick={() =>
                    task(async () => {
                      setUser((await api.delete('/profile/avatar')).data.data);
                      setPreview(null);
                    }, 'Photo removed.')
                  }
                >
                  Remove
                </button>
              )}
            </div>
            <form
              onSubmit={(e) =>
                form(
                  e,
                  async (v) =>
                    setUser(
                      (
                        await api.patch('/profile', {
                          ...v,
                          version: u.version,
                        })
                      ).data.data,
                    ),
                  'Profile saved.',
                )
              }
            >
              <Field
                label="Full name"
                name="name"
                value={nameDraft}
                onChange={(e) => setNameDraft(e.target.value)}
                required
                maxLength={100}
              />
              <Field label="Email" name="email" value={u.email} readOnly />
              <button className="primary" disabled={busy}>
                Save changes
              </button>
            </form>
            <details>
              <summary>Change email</summary>
              <form
                onSubmit={(e) =>
                  form(
                    e,
                    (v) => api.post('/profile/change-email', v),
                    'Check your new email for a confirmation link.',
                  )
                }
              >
                <Field label="New email" name="email" type="email" required />
                <Field
                  label="Current password"
                  name="current_password"
                  type="password"
                  required
                />
                <button disabled={busy}>Send confirmation</button>
              </form>
            </details>
          </>
        )}
        {section === 'security' && (
          <>
            <form
              onSubmit={(e) =>
                form(e, async (v) => {
                  await api.post('/auth/change-password', v);
                  setUser(null);
                  navigate('/login', {
                    state: { notice: 'Password changed. Sign in again.' },
                  });
                })
              }
            >
              <Field
                label="Current password"
                name="current_password"
                autoComplete="current-password"
                type="password"
                required
              />
              <Field
                label="New password"
                name="password"
                type="password"
                autoComplete="new-password"
                required
                onChange={(e) => password(e.target.value)}
              />
              <Strength value={pw} />
              <Field
                label="Confirm password"
                name="password_confirmation"
                type="password"
                autoComplete="new-password"
                required
              />
              <button className="primary" disabled={busy}>
                Change password
              </button>
            </form>
            <button
              className="textbtn"
              disabled={busy}
              onClick={() => task(() => leave(true))}
            >
              Sign out all devices
            </button>
          </>
        )}
        {section === 'preferences' && (
          <form
            onSubmit={(e) =>
              form(
                e,
                async (v) => {
                  await api.patch('/preferences', v);
                  applyTheme(v.theme);
                  setUser({ ...u, theme: v.theme });
                },
                'Preferences saved.',
              )
            }
          >
            <label htmlFor="theme">Appearance</label>
            <select id="theme" name="theme" defaultValue={u.theme}>
              <option value="system">System</option>
              <option value="light">Light</option>
              <option value="dark">Dark</option>
            </select>
            <button className="primary" disabled={busy}>
              Save preferences
            </button>
          </form>
        )}
        {section === 'connections' && !loading && (
          <>
            {!(
              connections.available.length || connections.connected.length
            ) && <p>No sign-in providers are configured.</p>}
            {[
              ...new Set([...connections.connected, ...connections.available]),
            ].map((provider) => {
              const linked = connections.connected.includes(provider);
              return (
                <form
                  key={provider}
                  onSubmit={(e) =>
                    form(e, async (v) => {
                      if (linked)
                        await api.delete('/connections/' + provider, {
                          data: v,
                        });
                      else
                        window.location.assign(
                          (await api.post('/connections/' + provider, v)).data
                            .url,
                        );
                    })
                  }
                >
                  <h2>{provider === 'github' ? 'GitHub' : 'Google'}</h2>
                  <Field
                    label="Current password"
                    name="current_password"
                    type="password"
                    required
                  />
                  <button disabled={busy}>
                    {linked ? 'Disconnect' : 'Connect'}
                  </button>
                </form>
              );
            })}
          </>
        )}
        {isAdmin && (
          <nav className="tabbar">
            <Link to="/account/admin">Summary</Link>
            <Link to="/account/admin-users">Users</Link>
            <Link to="/account/admin-activity">Security activity</Link>
          </nav>
        )}
        {section === 'admin' && !loading && (
          <dl>
            {Object.entries(stats).map(([label, n]) => (
              <div className="dlrow" key={label}>
                <dt>{label.replace('_', ' ')}</dt>
                <dd>{n}</dd>
              </div>
            ))}
          </dl>
        )}
        {section === 'admin-users' && (
          <Field
            label="Search users"
            type="search"
            value={query}
            onChange={(e) => {
              search(e.target.value);
              paging(1);
            }}
          />
        )}
        {['', 'devices', 'activity', 'admin-users', 'admin-activity'].includes(
          section,
        ) && (
          <>
            {loading ? (
              <p role="status">Loading…</p>
            ) : !rows.length && !error ? (
              <p>No entries yet.</p>
            ) : (
              <ul className="entries">
                {(section === '' ? rows.slice(0, 3) : rows).map((r) => (
                  <li key={r.id}>
                    {section === 'devices' ? (
                      <>
                        <div>
                          <strong>
                            {device(r.device)}
                            {r.current ? ' · This device' : ''}
                          </strong>
                          <small>{date(r.last_used_at)}</small>
                        </div>
                        <button
                          disabled={busy}
                          onClick={() =>
                            task(async () => {
                              if (r.current) await leave();
                              else await api.delete('/sessions/' + r.id);
                            })
                          }
                        >
                          Sign out
                        </button>
                      </>
                    ) : section === 'admin-users' ? (
                      <>
                        <div>
                          <strong>{r.name}</strong>
                          <small>
                            {r.email} · {r.role}
                            {r.suspended ? ' · Suspended' : ''}
                          </small>
                        </div>
                        <details>
                          <summary>Manage</summary>
                          {[
                            [
                              'status',
                              r.suspended ? 'Activate' : 'Suspend',
                              { suspended: !r.suspended },
                            ],
                            [
                              'roles',
                              r.role === 'admin' ? 'Make user' : 'Make admin',
                              { role: r.role === 'admin' ? 'user' : 'admin' },
                            ],
                          ].map(([op, label, body]) => (
                            <button
                              key={String(op)}
                              onClick={() => {
                                if (
                                  confirm(String(label) + ' ' + r.email + '?')
                                )
                                  task(() =>
                                    api.patch(
                                      '/admin/users/' + r.id + '/' + op,
                                      body,
                                    ),
                                  );
                              }}
                            >
                              {String(label)}
                            </button>
                          ))}
                          <button
                            onClick={() =>
                              task(() =>
                                api.post(
                                  '/admin/users/' + r.id + '/revoke-sessions',
                                ),
                              )
                            }
                          >
                            Revoke sessions
                          </button>
                        </details>
                      </>
                    ) : (
                      <>
                        <strong>{r.event}</strong>
                        <small>{date(r.created_at)}</small>
                      </>
                    )}
                  </li>
                ))}
              </ul>
            )}
            {section !== '' && last > 1 && (
              <div className="tabbar">
                <button disabled={page === 1} onClick={() => paging(page - 1)}>
                  Previous
                </button>
                <span>
                  {page} / {last}
                </span>
                <button
                  disabled={page === last}
                  onClick={() => paging(page + 1)}
                >
                  Next
                </button>
              </div>
            )}
          </>
        )}
      </section>
    </main>
  );
}
