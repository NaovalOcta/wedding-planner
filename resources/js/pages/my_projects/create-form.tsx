// import { Form, Head, Link } from '@inertiajs/react';
// import { manage_project as admin_manage_project } from '@/routes/admin';
// import { create as admin_manage_project_create } from '@/routes/admin/manage_project';
// import { Button } from '@/components/ui/button';
// import { Spinner } from '@/components/ui/spinner';
// import WeddingFormInfoPanel from '@/components/invited_projects/project-information-panel';
// import ProjectHeader from '@/components/invited_projects/project-header';
// import ProjectBasicInfoSection from '@/components/invited_projects/project-basic-info';
// import ProjectAddressSection from '@/components/invited_projects/project-address-info';

// export default function CreateForm() {
//   return (
//     <>
//       <Head title="Create Wedding Project" />
//       <div className="min-h-full bg-background p-4 sm:p-6 lg:p-10">
//         <div className="mx-auto">
//           {/* Header */}
//           <ProjectHeader
//             title="Create Wedding Project"
//             description="Lengkapi informasi pernikahan untuk memulai perencanaan."
//           />
//           {/* Information */}
//           <Form
//             action=""
//             method="POST"
//             className="grid gap-6 grid-cols-1 md:grid-cols-[290px_minmax(0,1fr)]"
//           >
//             {({ processing, errors }) => (
//               <>
//                 {/* Wedding Information Panel */}
//                 <WeddingFormInfoPanel />
//                 {/* Main Form */}
//                 <div className="rounded-2xl border border-border bg-white p-5 shadow-sm sm:p-7">
//                   {/* Basic Information */}
//                   <ProjectBasicInfoSection
//                     processing={processing}
//                     errors={errors}
//                   />
//                   {/* Address Information */}
//                   <ProjectAddressSection
//                     processing={processing}
//                     errors={errors}
//                   />
//                   {/* Form Actions */}
//                   <div className="mt-8 flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">
//                     <Button
//                       type="button"
//                       variant="outline"
//                       asChild
//                     >
//                       <Link href={admin_manage_project()}>Cancel</Link>
//                     </Button>
//                     <Button
//                       type="submit"
//                       disabled={processing}
//                       tabIndex={11}
//                     >
//                       {processing && <Spinner />}
//                       Create Wedding Project
//                     </Button>
//                   </div>
//                 </div>
//               </>
//             )}
//           </Form>
//         </div>
//       </div>
//     </>
//   );
// }

// CreateForm.layout = {
//   breadcrumbs: [
//     {
//       title: 'Create Project',
//       href: admin_manage_project_create(),
//     },
//   ],
// };