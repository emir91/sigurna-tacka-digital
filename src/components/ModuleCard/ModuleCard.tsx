import { Link } from 'react-router';
import type { Module } from '../../types/module';
import { getModuleIcon } from '../../utils/moduleIcons';
import styles from './ModuleCard.module.css';

interface ModuleCardProps {
  module: Module;
  number: number;
}

const ModuleCard = ({ module, number }: ModuleCardProps) => (
  <Link
    to={module.moduleType === 'support' ? '/podrska' : `/moduli/${encodeURIComponent(module.slug)}`}
    className={styles.card}
    aria-label={`Modul ${number}: ${module.title}`}
  >
    <span className={styles.number}>{number}</span>
    <img
      className={styles.icon}
      src={getModuleIcon(module.iconKey)}
      alt=""
      width={40}
      height={40}
    />
    <h2 className={styles.title}>{module.title}</h2>
  </Link>
);

export default ModuleCard;
