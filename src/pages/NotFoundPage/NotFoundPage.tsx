import Button from '../../components/Button/Button';
import styles from './NotFoundPage.module.css';

const NotFoundPage = () => (
  <section className={styles.page}>
    <h1 className={styles.title}>Stranica nije pronađena</h1>
    <p className={styles.description}>
      Adresa koju ste otvorili ne postoji ili je promijenjena.
    </p>
    <Button to="/">Na početnu stranicu</Button>
  </section>
);

export default NotFoundPage;
