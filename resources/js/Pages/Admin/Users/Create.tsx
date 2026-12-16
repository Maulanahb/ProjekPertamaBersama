import type { UserFormProps } from '@/types/admin';
import UserForm from './UserForm';

export default function Create(props: UserFormProps) {
    return <UserForm {...props} />;
}
