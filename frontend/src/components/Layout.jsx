import { useEffect, useState } from 'react'
import { Link, NavLink, Outlet, useLocation, useNavigate } from 'react-router-dom'
import { useAuth } from '../context/AuthContext'
import NotificationBell from './NotificationBell'

function useTheme() {
  const [theme, setTheme] = useState(() => localStorage.getItem('kf-theme') ?? (matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light'))
  useEffect(() => {
    document.documentElement.dataset.theme = theme
    localStorage.setItem('kf-theme', theme)
  }, [theme])
  return [theme, () => setTheme((t) => (t === 'dark' ? 'light' : 'dark'))]
}

export default function Layout() {
  const { user, can, logout, serverDown } = useAuth()
  const [theme, toggleTheme] = useTheme()
  const [menuOpen, setMenuOpen] = useState(false)
  const navigate = useNavigate()
  const location = useLocation()

  useEffect(() => {
    setMenuOpen(false)
    window.scrollTo(0, 0)
  }, [location.pathname])

  const handleLogout = async () => {
    await logout()
    navigate('/')
  }

  return (
    <div className="app">
      <a href="#main" className="skip-link">Preskoči na sadržaj</a>
      <header className="header">
        <div className="container header-inner">
          <Link to="/" className="logo" aria-label="KvartFix – početna">
            <span className="logo-mark" aria-hidden="true">🛠️</span>
            <span>Kvart<strong>Fix</strong></span>
          </Link>

          <button className="menu-toggle" aria-expanded={menuOpen} aria-controls="main-nav" onClick={() => setMenuOpen((o) => !o)}>
            <span className="sr-only">Izbornik</span>☰
          </button>

          <nav id="main-nav" className={`nav ${menuOpen ? 'open' : ''}`}>
            <NavLink to="/prijave">Prijave</NavLink>
            <NavLink to="/karta">Karta</NavLink>
            <NavLink to="/vijesti">Vijesti</NavLink>
            <NavLink to="/statistika">Statistika</NavLink>
            <NavLink to="/o-projektu">O projektu</NavLink>
            {can('admin.access') && <NavLink to="/admin" className="nav-admin">Administracija</NavLink>}
            <div className="nav-actions">
              <button className="icon-btn" onClick={toggleTheme} aria-label={theme === 'dark' ? 'Svijetla tema' : 'Tamna tema'} title="Promijeni temu">
                {theme === 'dark' ? '☀️' : '🌙'}
              </button>
              {user ? (
                <>
                  <NotificationBell />
                  <NavLink to="/profil" className="avatar-link" title="Moj profil">
                    <span className="avatar" aria-hidden="true">{user.firstName[0]}{user.lastName[0]}</span>
                    <span className="nav-username">{user.firstName}</span>
                  </NavLink>
                  <button className="btn btn-ghost btn-sm" onClick={handleLogout}>Odjava</button>
                </>
              ) : (
                <>
                  <NavLink to="/prijava" className="btn btn-ghost btn-sm">Prijava</NavLink>
                  <NavLink to="/registracija" className="btn btn-outline btn-sm">Registracija</NavLink>
                </>
              )}
              <Link to="/prijave/nova" className="btn btn-primary btn-sm">+ Prijavi problem</Link>
            </div>
          </nav>
        </div>
      </header>

      {serverDown && (
        <div className="banner banner-error" role="alert">
          📡 Poslužitelj trenutno nije dostupan. Neki podaci možda se neće prikazati.
        </div>
      )}

      <main id="main">
        <Outlet />
      </main>

      <footer className="footer">
        <div className="container footer-inner">
          <div>
            <div className="logo"><span aria-hidden="true">🛠️</span> Kvart<strong>Fix</strong></div>
            <p className="muted small">Prijavi. Prati. Riješi. Zajedno za uredniji kvart.</p>
          </div>
          <div className="footer-links">
            <Link to="/prijave/nova">Prijavi problem</Link>
            <Link to="/vijesti">Vijesti</Link>
            <Link to="/statistika">Statistika</Link>
            <Link to="/o-projektu">O projektu</Link>
          </div>
          <p className="muted small">
            Karte i adrese: © <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noreferrer">OpenStreetMap</a> suradnici.
            Studentski projekt NTPWS.
          </p>
        </div>
      </footer>
    </div>
  )
}
