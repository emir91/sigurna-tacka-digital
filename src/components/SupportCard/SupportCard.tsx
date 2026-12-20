import { Link } from 'react-router';
import type { SupportCategory } from '../../types/support';
import styles from './SupportCard.module.css';

interface SupportCardProps {
  category: SupportCategory;
}

const SupportCard = ({ category }: SupportCardProps) => (
  <Link to={`/podrska/${encodeURIComponent(category.slug)}`} className={styles.card}>
    <img
      className={styles.icon}
      src={category.iconSrc}
      alt=""
      width={40}
      height={40}
    />
    <h2 className={styles.title}>{category.title}</h2>
  </Link>
);

export default SupportCard;
