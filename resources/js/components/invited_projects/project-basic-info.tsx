import InputError from "../input-error";
import { Input } from "../ui/input";
import { InputDate } from "../ui/input-date";
import { TextArea } from "../ui/input-text-area";
import { InputTime } from "../ui/input-time";
import { Label } from "../ui/label";

type ProjectBasicInfoSectionProps = {
  processing: boolean,
  errors: Record<string, string>;
}

export default function ProjectBasicInfoSection({ processing, errors }: ProjectBasicInfoSectionProps) {
  return (
    <>
      {/* Basic Information */}
      <section>
        <div className="mb-5 flex flex-col sm:flex-row items-center gap-5">
          <div className="flex h-10 w-10 items-center justify-center rounded-xl bg-card-secondary text-accent">
            <i className="fa-solid fa-user" />
          </div>
          <div className="text-center sm:text-start">
            <h2 className="text-lg font-semibold text-foreground">
              Basic Information
            </h2>
            <p className="text-sm text-muted-foreground">
              Informasi utama mengenai wedding project Anda.
            </p>
          </div>
        </div>
        <div className="grid gap-5">
          {/* Wedding Name */}
          <div className="grid gap-2">
            <Label htmlFor="wedding_name">
              Wedding Name <span className="text-red-500">*</span>
            </Label>
            <Input
              id="wedding_name"
              type="text"
              name="wedding_name"
              required
              autoFocus
              tabIndex={1}
              autoComplete="off"
              placeholder="Contoh: Andi & Sarah Wedding"
            />
            <InputError message={errors.wedding_name} />
          </div>

          {/* Bride and Groom */}
          <div className="grid gap-5 grid-cols-1 lg:grid-cols-2">
            <div className="grid gap-2">
              <Label htmlFor="bride_name">
                Bride Name <span className="text-red-500">*</span>
              </Label>
              <Input
                id="bride_name"
                type="text"
                name="bride_name"
                required
                tabIndex={2}
                autoComplete="off"
                placeholder="Contoh: Sarah Putri"
              />
              <InputError message={errors.bride_name} />
            </div>

            <div className="grid gap-2">
              <Label htmlFor="groom_name">
                Groom Name <span className="text-red-500">*</span>
              </Label>
              <Input
                id="groom_name"
                type="text"
                name="groom_name"
                required
                tabIndex={3}
                autoComplete="off"
                placeholder="Contoh: Andi Saputra"
              />
              <InputError message={errors.groom_name} />
            </div>
          </div>

          {/* Date and Time */}
          <div className="grid gap-5 grid-cols-1 lg:grid-cols-2 overflow-hidden ">
            <div className="grid gap-2">
              <Label htmlFor="wedding_date">
                Wedding Start Date <span className="text-red-500">*</span>
              </Label>
              <InputDate
                id="wedding_date"
                name="wedding_date"
                required
                tabIndex={4}
                placeholder="Pilih tanggal pernikahan"
              />
              <InputError message={errors.wedding_date} />
            </div>

            <div className="grid gap-2">
              <Label htmlFor="wedding_end_date">
                Wedding End Date <span className="text-red-500">*</span>
              </Label>
              <InputDate
                id="wedding_end_date"
                name="wedding_end_date"
                required
                tabIndex={5}
                placeholder="Pilih tanggal pernikahan"
              />
              <InputError message={errors.wedding_end_date} />
            </div>
          </div>

          {/* Initial Guest Count */}
          <div className="grid gap-2">
            <Label htmlFor="initial_guest_count">
              Initial Guest Count{' '}
              <span className="text-red-500">*</span>
            </Label>
            <Input
              id="initial_guest_count"
              type="number"
              name="initial_guest_count"
              required
              min={0}
              tabIndex={6}
              placeholder="Contoh: 100"
            />
            <InputError message={errors.initial_guest_count} />
          </div>

          {/* Description */}
          <div className="grid gap-2">
            <Label htmlFor="description">Description</Label>
            <TextArea
              id="description"
              name="description"
              tabIndex={7}
              placeholder="Ceritakan konsep, tema, atau catatan penting mengenai pernikahan Anda..."
              className="h-50"
            />
            <InputError message={errors.description} />
          </div>
        </div>
      </section>
    </>
  )
}