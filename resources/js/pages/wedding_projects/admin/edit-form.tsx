import { Form, Head, Link } from '@inertiajs/react';
import { manage_project as admin_manage_project } from '@/routes/admin';
import { edit as admin_manage_project_edit } from '@/routes/admin/manage_project';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import WeddingFormInfoPanel from '@/components/wedding_project/project-information-panel';
import ProjectAddressSection from '@/components/wedding_project/project-address-info';
import ProjectBasicInfoSection from '@/components/wedding_project/project-basic-info';

export default function EditForm() {
  return (
    <>
      <Head title="Create Wedding Project" />
      <div className="min-h-full bg-background p-4 sm:p-6 lg:p-10">
        <div className="mx-auto">
          {/* Header */}
          <div className="mb-6 flex items-center justify-between gap-4">
            <div className="gap-5 flex flex-col items-start">
              <Link
                href={admin_manage_project()}
                className="gap-5 flex items-center justify-start rounded-lg text-muted-foreground hover:text-accent"
              >
                <i className="fa-solid fa-arrow-left" />
                <span>
                  Manage Wedding Project
                </span>
              </Link>
              <div>
                <h1 className="text-2xl font-semibold tracking-tight text-foreground sm:text-3xl">
                  Edit Wedding Project
                </h1>
                <p className="mt-1 text-sm text-muted-foreground">
                  Ubah informasi pernikahan yang sudah anda buat.
                </p>
              </div>
            </div>
          </div>
          {/* Information */}
          <Form
            action=""
            method="POST"
            className="grid gap-6 lg:grid-cols-[310px_minmax(0,1fr)]"
          >
            {({ processing, errors }) => (
              <>
                {/* Wedding Information Panel */}
                <WeddingFormInfoPanel />
                {/* Main Form */}
                <div className="rounded-2xl border border-border bg-white p-5 shadow-sm sm:p-7">
                  {/* Basic Information */}
                  <ProjectBasicInfoSection
                    processing={processing}
                    errors={errors}
                  />
                  {/* Address Information */}
                  <ProjectAddressSection
                    processing={processing}
                    errors={errors}
                  />
                  {/* Form Actions */}
                  <div className="mt-8 flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">
                    <Button
                      type="button"
                      variant="outline"
                      asChild
                    >
                      <Link href={admin_manage_project()}>Cancel</Link>
                    </Button>
                    <Button
                      type="submit"
                      disabled={processing}
                      tabIndex={11}
                    >
                      {processing && <Spinner />}
                      Update Wedding Project
                    </Button>
                  </div>
                </div>
              </>
            )}
          </Form>
        </div>
      </div>
    </>
  );
}

EditForm.layout = {
  breadcrumbs: [
    {
      title: 'Edit Project',
      href: admin_manage_project_edit({ id: 1 }),
    },
  ],
};

