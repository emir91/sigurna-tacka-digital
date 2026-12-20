import { Route, Routes } from 'react-router';
import AppLayout from './AppLayout';
import HomePage from './pages/HomePage/HomePage';
import ModulePage from './pages/ModulePage/ModulePage';
import ModulesPage from './pages/ModulesPage/ModulesPage';
import NotFoundPage from './pages/NotFoundPage/NotFoundPage';
import SupportPage from './pages/SupportPage/SupportPage';
import SupportDetailPage from './pages/SupportDetailPage/SupportDetailPage';

const App = () => {
  return (
    <Routes>
      <Route element={<AppLayout />}>
        <Route index element={<HomePage />} />
        <Route path="moduli" element={<ModulesPage />} />
        <Route path="moduli/:slug" element={<ModulePage />} />
        <Route path="podrska" element={<SupportPage />} />
        <Route path="podrska/:slug" element={<SupportDetailPage />} />
        <Route path="*" element={<NotFoundPage />} />
      </Route>
    </Routes>
  );
};

export default App;


