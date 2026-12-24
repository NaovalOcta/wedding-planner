import Management from '../project/appointment/appointment-manage';
import type { AppointmentManagementProps } from '@/types/project/appointment';

export default function AppointmentPage(props: AppointmentManagementProps) {
    return <Management {...props} />;
}
