import { ReactNode } from 'react';

export type DrawerFormProps = {
    /** true → drawer visible */
    isOpen: boolean;
    /** close handler (also used for ESC & overlay click) */
    onClose: () => void;
    /** Header title */
    title: string;
    /** Optional header description */
    description?: string;
    /** The form / any UI that lives inside the drawer */
    children: ReactNode;
    appearance?: 'ctm';
};
