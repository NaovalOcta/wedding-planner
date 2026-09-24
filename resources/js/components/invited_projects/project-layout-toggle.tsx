import { Button } from "../ui/button";

interface ProjectLayoutToggleProps {
  layoutView: 'grid' | 'table';
  handleViewChange: (newLayout: 'grid' | 'table') => void;
}

export default function ProjectLayoutToggle({ layoutView, handleViewChange }: ProjectLayoutToggleProps) {
  return (
    <>
      {/* Toggle Switcher View */}
      <div className="gap-2 flex flex-wrap flex-row justify-end items-center">
        <Button
          variant={layoutView === 'grid' ? 'default' : 'outline'}
          size="icon"
          onClick={() => handleViewChange('grid')}
          title="Grid View"
        >
          <div className="flex items-center justify-center">
            <i className="fa-solid fa-border-all text-lg leading-none"></i>
          </div>
        </Button>

        <Button
          variant={layoutView === 'table' ? 'default' : 'outline'}
          size="icon"
          onClick={() => handleViewChange('table')}
          title="Table View"
        >
          <div className="flex items-center justify-center">
            <i className="fa-solid fa-list text-lg leading-none"></i>
          </div>
        </Button>
      </div>
    </>
  )
}