import { Link, NavLink, Outlet } from 'react-router-dom'
import Icon from '../../components/Icon'
import { useApi } from '../../api/useApi'
import { ErrorState, Spinner } from '../../components/ui'
import { useAuth } from '../../context/AuthContext'
import { ROLE_LABELS } from '../../utils/format'

export function AdminLayout() {
  const { can, user } = useAuth()
  return (
    <div className="admin container">
      <aside className="admin-nav card">
        <p className="muted small">Prijavljeni ste kao<br /><strong>{user.firstName} {user.lastName}</strong><br />{ROLE_LABELS[user.role]}</p>
        <nav aria-label="Administracija">
          <NavLink end to="/admin"><Icon name="chart" /> Pregled</NavLink>
          {can('reports.manage') && <NavLink to="/admin/prijave"><Icon name="queue" /> Red prijava</NavLink>}
          {can('news.edit_own') && <NavLink to="/admin/vijesti"><Icon name="news" /> Vijesti</NavLink>}
          {can('news_categories.manage') && <NavLink to="/admin/kategorije-vijesti"><Icon name="tag" /> Kategorije vijesti</NavLink>}
          {can('report_categories.manage') && <NavLink to="/admin/kategorije-prijava"><Icon name="folder" /> Kategorije prijava</NavLink>}
          {can('users.manage') && <NavLink to="/admin/korisnici"><Icon name="users" /> Korisnici</NavLink>}
          {can('activity.view') && <NavLink to="/admin/aktivnosti"><Icon name="log" /> Zapisnik aktivnosti</NavLink>}
        </nav>
      </aside>
      <section className="admin-main">
        <Outlet />
      </section>
    </div>
  )
}

export function AdminDashboard() {
  const { data, loading, error, reload } = useApi('/admin/pregled')
  if (loading) return <Spinner />
  if (error) return <ErrorState error={error} onRetry={reload} />
  return (
    <>
      <h1>Pregled</h1>
      {data.reports && (
        <>
          <h2>Prijave</h2>
          <div className="kpis">
            {data.reports.department && (
              <Link to="/admin/prijave?sluzba=moja&status=otvorene" className="kpi kpi-action"><span>Otvorene za moju službu · {data.reports.department}</span><strong>{data.reports.myDepartment}</strong></Link>
            )}
            <Link to="/admin/prijave?status=nova" className="kpi"><span>Nove (čekaju obradu)</span><strong>{data.reports.new}</strong></Link>
            <Link to="/admin/prijave?status=potvrdena,u_tijeku" className="kpi"><span>U obradi</span><strong>{data.reports.inProgress}</strong></Link>
            <Link to="/admin/prijave?prioritet=hitna&status=otvorene" className="kpi danger"><span>Hitne</span><strong>{data.reports.urgent}</strong></Link>
            <Link to="/admin/prijave?dodijeljene=1&status=otvorene" className="kpi"><span>Dodijeljene meni</span><strong>{data.reports.assignedToMe}</strong></Link>
            <div className="kpi warn"><span>Otvorene &gt; 7 dana</span><strong>{data.reports.overdue}</strong></div>
          </div>
        </>
      )}
      {data.news && (
        <>
          <h2>Vijesti</h2>
          <div className="kpis">
            <Link to="/admin/vijesti?status=draft" className="kpi"><span>Nacrti</span><strong>{data.news.draft}</strong></Link>
            <Link to="/admin/vijesti?status=published" className="kpi ok"><span>Objavljene</span><strong>{data.news.published}</strong></Link>
            <Link to="/admin/vijesti?status=withdrawn" className="kpi"><span>Povučene</span><strong>{data.news.withdrawn}</strong></Link>
            <Link to="/admin/vijesti/nova" className="kpi kpi-action"><span>Nova vijest</span><strong>＋</strong></Link>
          </div>
        </>
      )}
      {data.users && (
        <>
          <h2>Korisnici</h2>
          <div className="kpis">
            <Link to="/admin/korisnici" className="kpi"><span>Ukupno</span><strong>{data.users.total}</strong></Link>
            <Link to="/admin/korisnici?aktivan=0" className="kpi"><span>Deaktivirani</span><strong>{data.users.inactive}</strong></Link>
            <div className="kpi"><span>Novi (7 dana)</span><strong>{data.users.newLast7Days}</strong></div>
          </div>
        </>
      )}
    </>
  )
}
