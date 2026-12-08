import { lazy, Suspense } from 'react'
import { Link, Route, Routes } from 'react-router-dom'
import Layout from './components/Layout'
import RequireAuth from './components/RequireAuth'
import { EmptyState, Spinner } from './components/ui'
import About from './pages/About'
import { Login, Register } from './pages/AuthPages'
import Home from './pages/Home'
import MapPage from './pages/MapPage'
import NewsDetail from './pages/NewsDetail'
import NewsList from './pages/NewsList'
import Profile from './pages/Profile'
import ReportDetail from './pages/ReportDetail'
import ReportNew from './pages/ReportNew'
import ReportsList from './pages/ReportsList'
import Stats from './pages/Stats'
import Unsubscribe from './pages/Unsubscribe'

// Administracija se učitava tek kad je potrebna (manji početni paket)
const admin = (name, file) => lazy(() => import(`./pages/admin/${file}.jsx`).then((m) => ({ default: m[name] })))
const AdminLayout = admin("AdminLayout", "AdminLayout")
const AdminDashboard = admin("AdminDashboard", "AdminLayout")
const AdminNewsList = admin("AdminNewsList", "AdminNews")
const AdminNewsEdit = admin("AdminNewsEdit", "AdminNews")
const AdminNewsCategories = admin("AdminNewsCategories", "AdminManage")
const AdminReportCategories = admin("AdminReportCategories", "AdminManage")
const AdminUsers = admin("AdminUsers", "AdminManage")
const AdminReports = admin("AdminReports", "AdminManage")
const AdminActivity = admin("AdminActivity", "AdminManage")

function NotFound() {
  return (
    <div className="container section">
      <EmptyState icon="compass" title="Stranica ne postoji" action={<Link to="/" className="btn btn-primary">Na početnu</Link>}>
        Provjerite adresu ili se vratite na početnu stranicu.
      </EmptyState>
    </div>
  )
}

export default function App() {
  return (
    <Suspense fallback={<Spinner />}>
    <Routes>
      <Route element={<Layout />}>
        <Route index element={<Home />} />
        <Route path="prijave" element={<ReportsList />} />
        <Route path="prijave/nova" element={<ReportNew />} />
        <Route path="prijave/:id" element={<ReportDetail />} />
        <Route path="prijave/:id/odjava" element={<Unsubscribe />} />
        <Route path="karta" element={<MapPage />} />
        <Route path="vijesti" element={<NewsList />} />
        <Route path="vijesti/:slug" element={<NewsDetail />} />
        <Route path="statistika" element={<Stats />} />
        <Route path="o-projektu" element={<About />} />
        <Route path="prijava" element={<Login />} />
        <Route path="registracija" element={<Register />} />
        <Route path="profil" element={<RequireAuth><Profile /></RequireAuth>} />

        <Route path="admin" element={<RequireAuth permission="admin.access"><AdminLayout /></RequireAuth>}>
          <Route index element={<AdminDashboard />} />
          <Route path="prijave" element={<RequireAuth permission="reports.manage"><AdminReports /></RequireAuth>} />
          <Route path="vijesti" element={<RequireAuth permission="news.edit_own"><AdminNewsList /></RequireAuth>} />
          <Route path="vijesti/nova" element={<RequireAuth permission="news.create"><AdminNewsEdit /></RequireAuth>} />
          <Route path="vijesti/:id" element={<RequireAuth permission="news.edit_own"><AdminNewsEdit /></RequireAuth>} />
          <Route path="kategorije-vijesti" element={<RequireAuth permission="news_categories.manage"><AdminNewsCategories /></RequireAuth>} />
          <Route path="kategorije-prijava" element={<RequireAuth permission="report_categories.manage"><AdminReportCategories /></RequireAuth>} />
          <Route path="korisnici" element={<RequireAuth permission="users.manage"><AdminUsers /></RequireAuth>} />
          <Route path="aktivnosti" element={<RequireAuth permission="activity.view"><AdminActivity /></RequireAuth>} />
        </Route>

        <Route path="*" element={<NotFound />} />
      </Route>
    </Routes>
    </Suspense>
  )
}
