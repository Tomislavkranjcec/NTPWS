import { Navigate, useLocation } from 'react-router-dom'
import { useAuth } from '../context/AuthContext'
import { EmptyState, Spinner } from './ui'

/**
 * Zaštita ruta u sučelju. Ovo je SAMO pomoć korisniku – stvarna zaštita je provjera ovlasti na backendu.
 */
export default function RequireAuth({ permission, children }) {
  const { user, ready, can } = useAuth()
  const location = useLocation()
  if (!ready) return <Spinner />
  if (!user) return <Navigate to="/prijava" replace state={{ from: location.pathname + location.search }} />
  if (permission && !can(permission)) {
    return (
      <div className="container section">
        <EmptyState icon="lock" title="Nemate ovlasti">Ova stranica dostupna je samo korisnicima s odgovarajućom ulogom.</EmptyState>
      </div>
    )
  }
  return children
}
