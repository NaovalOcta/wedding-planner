export default function WeddingFormInfoPanel() {
  return (
    <>
      {/* Right Information Panel */}
      <aside className="h-fit space-y-5 text-center sm:text-start break-all sm:break-normal">
        {/* Illustration / Introduction Card */}
        {/* <div className="rounded-2xl border border-border shadow-xs p-5 text-center bg-card">
          <div className="mx-auto mb-5 flex h-0 w-0 sm:h-12 sm:w-12 md:h-20 md:w-20 items-center justify-center rounded-full bg-card-secondary text-accent shadow-sm">
            <i className="fa-solid fa-ring fa-fw md:text-3xl" />
          </div>
          <h2 className="text-xl font-semibold text-foreground">
            Let's plan your
            <br />
            perfect day
          </h2>
          <p className="mt-3 text-sm leading-6 text-muted-foreground">
            Setiap detail kecil akan membantu Anda mempersiapkan
            pernikahan yang lebih terorganisir dan berkesan.
          </p>
        </div> */}
        {/* Information Card */}
        <div className="rounded-2xl border border-border bg-card p-5">
          <h3 className="mb-4 font-semibold text-foreground text-xl">
            Project Information
          </h3>
          <div className="space-y-4">
            <div className="flex flex-col sm:flex-row items-center sm:items-start gap-5">
              <div className="mt-0.5 text-accent">
                <i className="fa-solid fa-circle-check fa-fw text-lg" />
              </div>
              <div>
                <p className="text-sm font-medium text-foreground">
                  Save your wedding details
                </p>
                <p className="mt-1 text-xs leading-5 text-muted-foreground ">
                  Data project akan digunakan sebagai dasar untuk
                  mengelola checklist, budget, guest, dan event.
                </p>
              </div>
            </div>
            <div className="flex flex-col sm:flex-row items-center sm:items-start gap-5">
              <div className="mt-0.5 text-accent">
                <i className="fa-solid fa-calendar-days fa-fw text-lg" />
              </div>
              <div>
                <p className="text-sm font-medium text-foreground">
                  Plan according to your date
                </p>
                <p className="mt-1 text-xs leading-5 text-muted-foreground">
                  Pastikan tanggal dan waktu pernikahan telah sesuai
                  sebelum membuat project.
                </p>
              </div>
            </div>
            <div className="flex flex-col sm:flex-row items-center sm:items-start gap-5">
              <div className="mt-0.5 text-accent">
                <i className="fa-solid fa-users fa-fw text-lg" />
              </div>
              <div>
                <p className="text-sm font-medium text-foreground">
                  Estimate your guests
                </p>
                <p className="mt-1 text-xs leading-5 text-muted-foreground">
                  Jumlah tamu awal dapat diperbarui kembali melalui
                  fitur Guest Management.
                </p>
              </div>
            </div>
          </div>
        </div>
      </aside>
    </>
  )
}