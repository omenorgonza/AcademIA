import React from 'react';
import { createRoot } from 'react-dom/client';
import './styles.css';

type Activity = { subject: string; title: string; minutes: number; category: 'Entrega' | 'Examen' | 'Refuerzo' | 'Lectura' };

const demo: Activity[] = [
  { subject: 'Matemáticas', title: 'Resolver ejercicios para entregar', minutes: 25, category: 'Entrega' },
  { subject: 'Física y Química', title: 'Preparar examen del viernes', minutes: 35, category: 'Examen' },
  { subject: 'Italiano', title: 'Revisión de verbos irregulares', minutes: 20, category: 'Refuerzo' },
  { subject: 'Lengua', title: 'Lectura y preguntas de comprensión', minutes: 15, category: 'Lectura' },
];

function App() {
  const [completed, setCompleted] = React.useState<number[]>([]);
  const total = demo.reduce((sum, activity) => sum + activity.minutes, 0);
  const finished = demo.reduce((sum, activity, index) => sum + (completed.includes(index) ? activity.minutes : 0), 0);

  return <main className="layout">
    <header><div><p className="eyebrow">AcademIA · Demostración</p><h1>Tu plan de hoy</h1><p>Una sesión a la vez, a tu ritmo.</p></div><span className="pill">2.º ESO</span></header>
    <section className="stats" aria-label="Resumen semanal">
      <article><small>Tiempo previsto</small><strong>{total} min</strong></article>
      <article><small>Completado</small><strong>{finished} min</strong></article>
      <article><small>Kudos (demo)</small><strong>{completed.length * 10} ★</strong></article>
    </section>
    <section><h2>Actividades</h2><p className="muted">Primero las entregas y exámenes. Los datos son ilustrativos y no se guardan.</p>
      <div className="activities">{demo.map((activity, index) => <label className="activity" key={index}>
        <input type="checkbox" checked={completed.includes(index)} onChange={() => setCompleted(current => current.includes(index) ? current.filter(i => i !== index) : [...current, index])} />
        <span><b>{activity.subject}</b><span>{activity.title}</span></span>
        <span className="right"><em>{activity.category}</em><small>{activity.minutes} min</small></span>
      </label>)}</div>
    </section>
    <aside><h2>Áreas que reforzar</h2><div className="tags"><span>Italiano · alta</span><span>Matemáticas</span><span>Lengua</span></div></aside>
    <footer>Prototipo sin autenticación, backend conectado ni evaluaciones reales. No introducir datos personales.</footer>
  </main>;
}

createRoot(document.getElementById('root')!).render(<React.StrictMode><App /></React.StrictMode>);
