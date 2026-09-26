// import { Head, Link, router, usePage } from '@inertiajs/react';
// import { manage_project as admin_manage_project } from '@/routes/admin';
// import { create as admin_manage_project_create } from '@/routes/admin/manage_project';
// import { Button } from '@/components/ui/button';
// import ProjectCard from '@/components/invited_projects/project-card';
// import ProjectDashboardCard from '@/components/invited_projects/project-dashboard-card';
// import { useEffect, useState } from 'react';
// import ProjectTable from '@/components/invited_projects/project-table';
// import { WeddingProjectItem } from '@/types/wedding-projects';
// import ProjectLayoutToggle from '@/components/invited_projects/project-layout-toggle';
// import { Input } from '@/components/ui/input';
// import { SearchBar } from '@/components/search-bar';

// const projectDummyData: WeddingProjectItem[] = [
//   {
//     id: 0,
//     status: "in progress",
//     weddingName: "Ari & Junior",
//     weddingDate: "14 Januari 2030",
//     weddingVenue: "Swiss Grand Hotel Seoul",
//     weddingCity: "Swiss",
//     weddingGuests: 50,
//   },
//   {
//     id: 1,
//     status: "completed",
//     weddingName: "Dian & Bagas",
//     weddingDate: "20 Desember 2024",
//     weddingVenue: "The Allure Grand Ballroom",
//     weddingCity: "Jakarta",
//     weddingGuests: 45,
//   },
//   {
//     id: 2,
//     status: "canceled",
//     weddingName: "Udin & Titi",
//     weddingDate: "20 Desember 2024",
//     weddingVenue: "The Imaginary Dream",
//     weddingCity: "Bandung",
//     weddingGuests: 20,
//   },
// ];

// export default function ManageProject() {
//   // Get URL & Query Parameters from Inertia
//   const { url } = usePage();
//   const searchParams = new URLSearchParams(url.split('?')[1] || '');
//   const currentLayoutParam = searchParams.get('layout');

//   // Initialize State Based on 'layout' Query Parameter in URL (default 'card' if not exists)
//   const [layoutView, setLayoutView] = useState<'grid' | 'table'>(
//     currentLayoutParam === 'table' ? 'table' : 'grid'
//   );

//   // Sync State if URL Changed
//   useEffect(() => {
//     if (currentLayoutParam === 'table') {
//       setLayoutView('table');
//     } else {
//       setLayoutView('grid');
//     }
//   }, [currentLayoutParam]);

//   // Handler for Change View and Update Query Parameter
//   const handleViewChange = (newLayout: 'grid' | 'table') => {
//     setLayoutView(newLayout);

//     router.get(
//       admin_manage_project(),
//       {
//         layout: newLayout
//       }
//     );
//   };

//   return (
//     <>
//       <Head title="Manage Project" />
//       <div className="m-5 sm:m-10 space-y-5">
//         <div className="break-all sm:break-normal gap-5 flex flex-col md:flex-row justify-between items-center text-center md:text-start">
//           <div>
//             <h1 className="text-3xl text-foreground font-semibold">My Project Management</h1>
//             <p className="text-muted-foreground">Kelola projek pernikahanmu disini</p>
//           </div>
//           <Button className="hover:text-white">
//             <Link href={admin_manage_project_create()} className="flex flex-row items-center">
//               <i className="fa-solid fa-plus mr-2 hover:text-white"></i>
//               <p>Buat Proyek Baru</p>
//             </Link>
//           </Button>
//         </div>

//         {/* Dashboard Cards */}
//         <div className="gap-7 grid grid-cols-1 sm:grid-cols-[repeat(auto-fit,minmax(250px,1fr))]">
//           <ProjectDashboardCard title="Total Project" count={3} iconVariant="folder" />
//           <ProjectDashboardCard title="In Progress" count={1} iconVariant="in progress" />
//           <ProjectDashboardCard title="Completed" count={1} iconVariant="completed" />
//           <ProjectDashboardCard title="Canceled" count={1} iconVariant="canceled" />
//         </div>

//         <div className="gap-5 flex flex-col md:flex-row items-center justify-between">
//           {/* Search Bar */}
//           <SearchBar
//             id="search_bar"
//             name="search_bar"
//             placeholder="Cari project yang anda inginkan..."
//           />
//           {/* Toggle Switcher View */}
//           <ProjectLayoutToggle
//             layoutView={layoutView}
//             handleViewChange={handleViewChange}
//           />
//         </div>

//         {/* Render View Berdasarkan State layoutView */}
//         {layoutView === 'grid' ? (
//           <div className="bg-card flex p-5 sm:p-10 gap-10 flex-1 flex-col overflow-x-auto rounded-xl border border-border shadow-sm">
//             <div className="gap-8 grid grid-cols-1 sm:grid-cols-[repeat(auto-fill,minmax(320px,1fr))]">
//               {projectDummyData.length > 0 &&
//                 projectDummyData.map((project) => (
//                   <ProjectCard key={project.id} project={project} />
//                 ))}
//             </div>
//           </div>
//         ) : (
//           <ProjectTable projects={projectDummyData} />
//         )}
//       </div>
//     </>
//   );
// }

// ManageProject.layout = {
//   breadcrumbs: [
//     {
//       title: 'Manage My Project',
//       href: admin_manage_project(),
//     },
//   ],
// };