import { flushSync } from 'react-dom'
import { useNavigate } from 'react-router-dom'

/**
 * Kontinuitet: broj prijave (0014) „prelazi” iz retka popisa ili potvrde na naslovnici
 * u odrezak potvrde na detalju (View Transitions API). Ime prijelaza dobiva samo
 * kliknuti broj, pa na stranici nikad nema dva elementa istog imena.
 * Bez podrške preglednika ili uz modifikatorske tipke ponaša se kao obična poveznica.
 */
export function useReportTransition() {
  const navigate = useNavigate()
  return (event, to) => {
    if (!document.startViewTransition || event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return
    const source = event.currentTarget.closest('.row, .receipt')?.querySelector('.row-no, .receipt-no')
    event.preventDefault()
    if (source) source.style.viewTransitionName = 'kf-report-no'
    const transition = document.startViewTransition(() => flushSync(() => navigate(to)))
    transition.finished.finally(() => source && (source.style.viewTransitionName = ''))
  }
}
