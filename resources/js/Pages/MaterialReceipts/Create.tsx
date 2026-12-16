import ReceiptForm from '@/Pages/MaterialReceipts/ReceiptForm';
import type { ReceiptCreateProps } from '@/types/inventory';

export default function Create(props: ReceiptCreateProps) {
    return <ReceiptForm {...props} />;
}
