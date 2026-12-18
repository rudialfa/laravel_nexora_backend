import { Component, useEffect, type ErrorInfo, type ReactNode } from 'react';
import { useLocation } from 'react-router-dom';

export function GulirKeAtas() {
  const { pathname } = useLocation();
  useEffect(() => {
    window.scrollTo(0, 0);
  }, [pathname]);
  return null;
}

type State = { rusak: boolean };

export class BatasGalat extends Component<{ children: ReactNode }, State> {
  state: State = { rusak: false };

  static getDerivedStateFromError(): State {
    return { rusak: true };
  }

  componentDidCatch(e: Error, info: ErrorInfo) {
    console.error(e, info.componentStack);
  }

  render() {
    if (!this.state.rusak) return this.props.children;
    return (
      <div className="card pad stack" style={{ margin: '40px auto', maxWidth: 480 }}>
        <h1>Terjadi kesalahan</h1>
        <p className="muted">Halaman ini gagal ditampilkan. Muat ulang, atau kembali ke beranda.</p>
        <div className="row">
          <button className="btn primary" onClick={() => window.location.reload()}>
            Muat ulang
          </button>
          <a className="btn" href="/">
            Beranda
          </a>
        </div>
      </div>
    );
  }
}