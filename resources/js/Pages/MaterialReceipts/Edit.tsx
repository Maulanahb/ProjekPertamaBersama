import ReceiptForm from '@/Pages/MaterialReceipts/ReceiptForm';
import type { ReceiptEditProps } from '@/types/inventory';

export default function Edit(props: ReceiptEditProps) {
    return <ReceiptForm {...props} />;
}
