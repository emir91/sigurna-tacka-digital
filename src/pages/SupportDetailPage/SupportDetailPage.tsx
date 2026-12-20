import { useParams } from 'react-router';
import BackLink from '../../components/BackLink/BackLink';
import { supportCategories } from '../../data/supportCategories';
import NotFoundPage from '../NotFoundPage/NotFoundPage';
import styles from './SupportDetailPage.module.css';

const SupportDetailPage = () => {
  const { slug } = useParams();
  const category = supportCategories.find(
    (item) => item.slug === slug || item.id === slug,
  );
  if (!category) return <NotFoundPage />;

  return (
    <section className={styles.page}>
      <BackLink to="/podrska" label="Treba mi podrška" />
      <h1 className={styles.title}>{category.detailTitle ?? category.title}</h1>
      <p className={styles.body}>{category.body}</p>
      <a className={styles.link} href={category.link.url}>
        {category.link.label}
      </a>
      {category.phones && category.phones.length > 0 && (
        <ul className={styles.phones}>
          {category.phones.map((phone) => (
            <li key={`${phone.label}-${phone.number}`}>
              {phone.label}: {phone.number}
            </li>
          ))}
        </ul>
      )}
    </section>
  );
};

export default SupportDetailPage;
