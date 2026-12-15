import '../../css/app.css';
import { createRoot } from 'react-dom/client';
import { AccountLayout } from './AccountLayout';
import { ErrorPage } from './ErrorPage';

// Entry point for server-rendered error pages (resources/views/errors).
const mount = document.getElementById('app');

if (mount) {
    createRoot(mount).render(<AccountLayout contentRef={null}>
        <ErrorPage status={Number(mount.dataset.status) || 500} />
    </AccountLayout>);
}
