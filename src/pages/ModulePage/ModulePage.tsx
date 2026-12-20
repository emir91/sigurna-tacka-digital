import { useEffect, useState } from 'react';
import { Navigate, useParams } from 'react-router';
import BackLink from '../../components/BackLink/BackLink';
import Button from '../../components/Button/Button';
import VideoPlayer from '../../components/VideoPlayer/VideoPlayer';
import type { Module } from '../../types/module';
import { getModulePosition } from '../../utils/modulePosition';
import {
  getModuleBySlug,
  getModules,
  ModuleApiError,
} from '../../utils/modulesApi';
import styles from './ModulePage.module.css';

type DetailState =
  | { status: 'loading' | 'error' | 'not-found' }
  | { status: 'success'; module: Module };

export const WorkbookLink = ({ module }: { module: Module }) =>
  module.workbook ? (
    <a className={styles.workbookLink} href={module.workbook.url} download={module.workbook.filename}>
      Preuzmi radnu svesku {module.title}
    </a>
  ) : null;

export const ModuleDetailView = ({
  slug,
  detail,
  collection,
  onRetry,
}: {
  slug: string;
  detail: DetailState;
  collection: Module[] | null;
  onRetry: () => void;
}) => {
  const module = detail.status === 'success' ? detail.module : null;
  const progress =
    module && collection ? getModulePosition(collection, module.id) : null;
  const title =
    module?.title ??
    (detail.status === 'not-found'
      ? 'Modul nije pronađen'
      : 'Edukativni modul');

  if (module?.moduleType === 'support') {
    return <Navigate to="/podrska" replace />;
  }

  return (
    <section className={styles.page}>
      <BackLink />
      <div className={styles.headingGroup}>
        <h1 className={styles.title} aria-live="polite">
          {title}
        </h1>
        {progress && (
          <p className={styles.progress}>
            Modul {progress.position} od {progress.total}
          </p>
        )}
      </div>
      {detail.status === 'loading' && <p role="status">Učitavanje modula...</p>}
      {detail.status === 'error' && (
        <div>
          <p role="alert">Trenutno nije moguće učitati modul.</p>
          <Button onClick={onRetry}>
            Pokušaj ponovo
          </Button>
        </div>
      )}
      {module && (
        <>
          <VideoPlayer
            key={slug}
            title={module.title}
            videoUrl={module.videoUrl}
            videoSource={module.videoSource}
            videoMimeType={module.videoMimeType}
          />
          {module.description && (
            <p className={styles.description}>{module.description}</p>
          )}
          <WorkbookLink module={module} />
        </>
      )}
    </section>
  );
};

const ModuleDetail = ({ slug }: { slug: string }) => {
  const [attempt, setAttempt] = useState(0);
  const [detail, setDetail] = useState<DetailState>({ status: 'loading' });
  const [collection, setCollection] = useState<Module[] | null>(null);

  useEffect(() => {
    const controller = new AbortController();
    getModuleBySlug(slug, controller.signal).then(
      (module) => {
        if (!controller.signal.aborted)
          setDetail({ status: 'success', module });
      },
      (error: unknown) => {
        if (!controller.signal.aborted) {
          setDetail({
            status:
              error instanceof ModuleApiError && error.kind === 'not-found'
                ? 'not-found'
                : 'error',
          });
        }
      },
    );
    getModules(controller.signal).then(
      ({ items }) => {
        if (!controller.signal.aborted) setCollection(items);
      },
      (error: unknown) => {
        if (!controller.signal.aborted) {
          console.warn('Module progress could not be loaded.', error);
          setCollection(null);
        }
      },
    );
    return () => controller.abort();
  }, [slug, attempt]);

  return (
    <ModuleDetailView
      slug={slug}
      detail={detail}
      collection={collection}
      onRetry={() => {
        setDetail({ status: 'loading' });
        setCollection(null);
        setAttempt((value) => value + 1);
      }}
    />
  );
};

const ModulePage = () => {
  const { slug = '' } = useParams();
  return <ModuleDetail key={slug} slug={slug} />;
};

export default ModulePage;
