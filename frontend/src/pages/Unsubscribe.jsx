import { useEffect, useState } from 'react'
import { Link, useParams, useSearchParams } from 'react-router-dom'
import { api } from '../api/client'
import Icon from '../components/Icon'
import { Spinner } from '../components/ui'
import { reportNo } from '../utils/format'

/** Odjava obavijesti e-poštom za prijavu poslanu bez računa (poveznica iz poruke). */
export default function Unsubscribe() {
  const { id } = useParams()
  const [params] = useSearchParams()
  const [state, setState] = useState({ loading: true, error: null })

  useEffect(() => {
    const signature = params.get('potpis') ?? ''
    api(`/prijave/${id}/odjava-obavijesti`, { method: 'POST', body: { potpis: signature } })
      .then(() => setState({ loading: false, error: null }))
      .catch((error) => setState({ loading: false, error }))
  }, [id, params])

  if (state.loading) return <Spinner label="Odjavljujem obavijesti…" />

  return (
    <div className="container section narrow">
      <div className="empty">
        <div className="empty-icon"><Icon name={state.error ? 'alert' : 'bellOff'} size={30} /></div>
        <h3>{state.error ? 'Odjava nije uspjela' : 'Obavijesti su isključene'}</h3>
        <p className="muted">
          {state.error
            ? `${state.error.message} Poveznicu iz poruke otvorite u cijelosti ili se javite nadležnoj službi.`
            : `Za prijavu ${reportNo(id)} više vam ne šaljemo poruke e-poštom. Stanje prijave i dalje možete provjeriti na njezinoj stranici.`}
        </p>
        <Link to={`/prijave/${id}`} className="btn btn-outline">Stanje prijave {reportNo(id)}</Link>
      </div>
    </div>
  )
}
