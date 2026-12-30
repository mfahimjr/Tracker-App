import { Component, type ErrorInfo, type ReactNode } from 'react'
import { ErrorState } from './ui'

interface Props {
  children: ReactNode
  title?: string
}

interface State {
  error: Error | null
}

// Catches a render error in one part of the app, so a crashing page shows an error instead of blanking
// everything. React needs a class component for this. Give it a `key` that changes on navigation (such as
// the path) so moving to another page starts clean.
export class ErrorBoundary extends Component<Props, State> {
  state: State = { error: null }

  static getDerivedStateFromError(error: Error): State {
    return { error }
  }

  componentDidCatch(error: Error, info: ErrorInfo) {
    console.error('Page crashed:', error, info.componentStack)
  }

  render() {
    if (!this.state.error) return this.props.children
    return (
      <ErrorState
        title={this.props.title ?? 'This page could not be shown'}
        message="Something went wrong while showing this page. Try again, or open another page from the menu."
        onRetry={() => this.setState({ error: null })}
      />
    )
  }
}
