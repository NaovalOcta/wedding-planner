import ManageVendor from '@/pages/project/vendor/vendor-manage';
import type { WeddingVendorIndexProps } from '@/types/project/vendor';

export default function WeddingVendorIndex(props: WeddingVendorIndexProps) {
    return <ManageVendor key={props.weddingId} {...props} />;
}
