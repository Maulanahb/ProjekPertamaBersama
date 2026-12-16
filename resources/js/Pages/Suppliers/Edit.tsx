import type { SupplierProps } from '@/types/supplier';
import SupplierForm from './SupplierForm';

export default function Edit({ supplier }: SupplierProps) {
    return <SupplierForm supplier={supplier} />;
}
