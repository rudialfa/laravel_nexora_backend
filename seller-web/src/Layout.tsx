import { NavLink, Outlet } from 'react-router-dom';
import { useAuth } from './auth';
import { LogoMerek } from './branding';
import { NAV } from './nav';

export default function Layout() {
  const { user, me, logout, can } = useAuth();
  const item = me ? NAV.filter((n) => !n.izin || can(n.izin)) : [{ path: '/ajukan', label: 'Ajukan buka toko', group: 'Toko' }];
  const grup: string[] = [];
  item.forEach((n) => {
    if (!grup.includes(n.group)) grup.push(n.group);
  });

  return (
    <div className="shell">
      <aside className="sidebar">
        <div className="brand">
          <LogoMerek akhiran="Seller" />
          <small>{me ? me.store.name : 'Belum punya toko'}</small>
        </div>
        <nav className="nav">
          {grup.map((g) => (
            <div key={g} className="nav-grup">
              <div className="nav-group">{g}</div>
              {item
                .filter((n) => n.group === g)
                .map((n) => (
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
        </nav>
      </aside>
      <div className="main">
        <header className="topbar">
          <span className="muted">
            {user?.name}{me ? (me.role === 'owner' ? ' (pemilik)' : ' (staf)') : ''}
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