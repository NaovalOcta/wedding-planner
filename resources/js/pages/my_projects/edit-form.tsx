// import { Form, Head, Link } from '@inertiajs/react';
// import { invited_projects as member_invited_project } from '@/routes/member';
// import { edit as invited_project_edit } from '@/routes/member/invited_projects';
// import { Button } from '@/components/ui/button';
// import { Spinner } from '@/components/ui/spinner';
// import WeddingFormInfoPanel from '@/components/invited_projects/project-information-panel';
// import ProjectAddressSection from '@/components/invited_projects/project-address-info';
// import ProjectBasicInfoSection from '@/components/invited_projects/project-basic-info';
// import ProjectHeader from '@/components/invited_projects/project-header';

// export default function EditForm() {
//   return (
//     <>
//       <Head title="Create Wedding Project" />
//       <div className="min-h-full bg-background p-4 sm:p-6 lg:p-10">
//         <div className="mx-auto">
//           {/* Header */}
//           <ProjectHeader
//             title="Edit Wedding Project"
//             description="Ubah informasi pernikahan yang sudah anda buat."
//           />
//           {/* Information */}
//           <Form
//             action=""
//             method="POST"
//             className="grid gap-6 lg:grid-cols-[310px_minmax(0,1fr)]"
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
//                       <Link href={member_invited_project()}>Cancel</Link>
//                     </Button>
//                     <Button
//                       type="submit"
//                       disabled={processing}
//                       tabIndex={11}
//                     >
//                       {processing && <Spinner />}
//                       Update Wedding Project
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

// EditForm.layout = {
//   breadcrumbs: [
//     {
//       title: 'Edit Project',
//       href: invited_project_edit({ id: 1 }),
//     },
//   ],
// };

