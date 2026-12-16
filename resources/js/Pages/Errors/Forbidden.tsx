import type { ErrorPageProps } from '@/types/public';
import { ErrorPage } from './NotFound';

export default function Forbidden(props: ErrorPageProps) {
    return <ErrorPage {...props} title="Akses Ditolak" />;
}
