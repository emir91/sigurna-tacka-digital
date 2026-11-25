import { useEffect, useState } from 'react';
import Button from '../../components/Button/Button';
import ModuleCard from '../../components/ModuleCard/ModuleCard';
import type { Module } from '../../types/module';
import { getModules } from '../../utils/modulesApi';
import styles from './ModulesPage.module.css';

type State =
  | { status: 'loading' }
  | { status: 'error' }
  | { status: 'success'; items: Module[] };

const ModulesPage = () => {
  const [state, setState] = useState<State>({ status: 'loading' });
  const [attempt, setAttempt] = useState(0);

  useEffect(() => {
    const controller = new AbortController();
    getModules(controller.signal).then(
      ({ items }) => {
        if (!controller.signal.aborted) setState({ status: 'success', items });
      },
      () => {
        if (!controller.signal.aborted) setState({ status: 'error' });
      },
    );
    return () => controller.abort();
  }, [attempt]);

  return (
    <section className={styles.page}>
      <h1 className={styles.heading}>Edukativni moduli</h1>
      <p className={styles.description}>
        Kratki video sadržaji za više znanja i sigurnosti.
      </p>
      {state.status === 'loading' && <p role="status">Učitavanje modula...</p>}
      {state.status === 'error' && (
        <div>
          <p role="alert">Trenutno nije moguće učitati module.</p>
          <Button
            onClick={() => {
              setState({ status: 'loading' });
              setAttempt((value) => value + 1);
            }}
          >
            Pokušaj ponovo
          </Button>
        </div>
      )}
      {state.status === 'success' &&
        (state.items.length === 0 ? (
          <p role="status">Edukativni moduli će uskoro biti dostupni.</p>
        ) : (
          <ul className={styles.grid}>
            {state.items.map((module, index) => (
              <li className={styles.gridItem} key={module.id}>
                <ModuleCard module={module} number={index + 1} />
              </li>
            ))}
          </ul>
        ))}
    </section>
  );
};

export default ModulesPage;
