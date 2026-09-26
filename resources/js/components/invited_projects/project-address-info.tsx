import InputError from "../input-error";
import { Input } from "../ui/input";
import { TextArea } from "../ui/input-text-area";
import { Label } from "../ui/label";

type ProjectAddressSectionProps = {
  processing: boolean,
  errors: Record<string, string>;
}

export default function ProjectAddressSection({ processing, errors }: ProjectAddressSectionProps) {
  return (
    <>
      {/* Basic Information */}
      <section>
        <div className="mt-10 mb-5 flex flex-col sm:flex-row items-center gap-5">
          <div className="flex h-10 w-10 items-center justify-center rounded-xl bg-card-secondary text-accent">
            <i className="fa-solid fa-location-dot" />
          </div>
          <div className="text-center sm:text-start">
            <h2 className="text-lg font-semibold text-foreground">
              Wedding Address
            </h2>
            <p className="text-sm text-muted-foreground">
              Tentukan lokasi pelaksanaan acara pernikahan.
            </p>
          </div>
        </div>
        <div className="grid gap-5">
          {/* City and Venue */}
          <div className="grid gap-5 grid-cols-1 lg:grid-cols-2">
            <div className="grid gap-2">
              <Label htmlFor="city">
                City <span className="text-red-500">*</span>
              </Label>
              <Input
                id="city"
                type="text"
                name="city"
                required
                tabIndex={8}
                autoComplete="address-level2"
                placeholder="Contoh: Jakarta"
              />
              <InputError message={errors.city} />
            </div>

            <div className="grid gap-2">
              <Label htmlFor="venue">
                Venue <span className="text-red-500">*</span>
              </Label>
              <Input
                id="venue"
                type="text"
                name="venue"
                required
                tabIndex={9}
                autoComplete="off"
                placeholder="Contoh: The Grand Ballroom"
              />
              <InputError message={errors.venue} />
            </div>
          </div>

          {/* Address */}
          <div className="grid gap-2">
            <Label htmlFor="address">
              Address <span className="text-red-500">*</span>
            </Label>
            <TextArea
              id="address"
              name="address"
              required
              tabIndex={10}
              placeholder="Contoh: Jl. Melati No. 12, Kecamatan..."
              className="h-20"
            />
            <InputError message={errors.address} />
          </div>
        </div>
      </section>
    </>
  )
}