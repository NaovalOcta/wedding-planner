import { Form, Head, Link } from '@inertiajs/react';
import { member_manage_project_create, member_manage_project } from '@/routes';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import WeddingFormInfoPanel from '@/components/wedding_project/project-information-panel';
import ProjectHeader from '@/components/wedding_project/project-header';
import ProjectBasicInfoSection from '@/components/wedding_project/project-basic-info';
import ProjectAddressSection from '@/components/wedding_project/project-address-info';
import InputError from '@/components/input-error';
import { Label } from '@/components/ui/label';
import { Input } from '@/components/ui/input';

export default function CreateForm() {
  return (
    <>
      <Head title="Create Wedding Project" />
      <div className="min-h-full bg-background p-4 sm:p-6 lg:p-10">
        <div className="w-full mx-auto flex flex-col items-center">
          {/* Header */}
          <ProjectHeader
            title="Gabung ke Projek Pernikahan"
            description="Silahkan masukkan kode undangan untuk menjadi member dan melihat progress pernikahan tersebut."
            variant="center"
          />
          {/* Information */}
          <Form
            action=""
            method="POST"
            className="mx-auto max-w-md flex items-center"
          >
            {({ processing, errors }) => (
              <>
                {/* Main Form */}
                <div className="flex flex-col items-center rounded-2xl border border-border bg-white p-5 shadow-sm sm:p-7">
                  {/* Basic Information */}
                  <section>
                    <div className="grid gap-2">
                      <Label htmlFor="invitation_code">
                        Kode Undangan <span className="text-red-500">*</span>
                      </Label>
                      <Input
                        id="invitation_code"
                        type="text"
                        name="invitation_code"
                        required
                        tabIndex={1}
                        autoComplete="off"
                        placeholder="Contoh: WDJ2026"
                      />
                      <InputError message={errors.invitation_code} />
                      <p className="mb-7 text-xs text-muted-foreground">
                        Anda dapat diundang sebagai member dengan akses hanya untuk melihat.
                      </p>
                    </div>
                  </section>
                  {/* Action Button */}
                  <Button
                    type="submit"
                    disabled={processing}
                    tabIndex={11}
                    className="w-full"
                  >
                    {processing && <Spinner />}
                    Gabung Projek
                  </Button>
                </div>
              </>
            )}
          </Form>
        </div>
      </div>
    </>
  );
}

CreateForm.layout = {
  breadcrumbs: [
    {
      title: 'Create Project',
      href: member_manage_project_create(),
    },
  ],
};