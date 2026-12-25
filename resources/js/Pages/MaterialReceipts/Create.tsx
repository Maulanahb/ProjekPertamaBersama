import ReceiptForm, { type FocusOrderContext } from '@/Pages/MaterialReceipts/ReceiptForm';
import type { ReceiptCreateProps, ReceiptItem } from '@/types/inventory';

type CreatePageProps = ReceiptCreateProps & {
    initialItems?: ReceiptItem[];
    focusOrderContext?: FocusOrderContext | null;
};

export default function Create(props: CreatePageProps) {
    return <ReceiptForm {...props} />;
}
