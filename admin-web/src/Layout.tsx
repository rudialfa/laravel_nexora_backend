import { NavLink, Outlet } from 'react-router-dom';
import { useAuth } from './auth';
import { LogoMerek } from './branding';
import { NAV } from './nav';

export default function Layout() {
  const { user, logout } = useAuth();
  const grup: string[] = [];
  NAV.forEach((n) => {
    if (!grup.includes(n.group)) grup.push(n.group);
  });

  return (
    <div className="shell">
      <aside className="sidebar">
        <div className="brand">
          <LogoMerek akhiran="Admin" />
        </div>
        {grup.map((g) => (
          <div key={g}>
            <div className="nav-group">{g}</div>
            {NAV.filter((n) => n.group === g).map((n) => (
              <NavLink
                key={n.path}
                to={n.path}
                end={n.path === '/'}
                className={({ isActive }) => 'nav-link' + (isActive ? ' active' : '')}
              >
                {n.label}
              </NavLink>
            ))}
          </div>
        ))}
      </aside>
      <div className="main">
        <header className="topbar">
          <span className="muted">
            {user?.name} ({user?.roles.join(', ')})
          </span>
          <button className="btn" onClick={() => void logout()}>
            Keluar
          </button>
        </header>
        <main className="content">
          <Outlet />
        </main>
      </div>
    </div>
  );
}