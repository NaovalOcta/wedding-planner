import { expect, test } from 'vite-plus/test';
import { matchesNavigationPath } from './use-current-url';

test('active navigation considers route segments and Wedding scope independently of the query', () => {
    const index = '/weddings/12/checklists';
    expect(matchesNavigationPath(index, '/weddings/12/checklists?sort=name')).toBe(true);
    expect(matchesNavigationPath(index, '/weddings/12/checklists/31?page=2', true)).toBe(true);
    expect(matchesNavigationPath(index, '/weddings/12/checklists-history', true)).toBe(false);
    expect(matchesNavigationPath(index, '/weddings/13/checklists/31', true)).toBe(false);
    expect(matchesNavigationPath('/weddings/12', '/weddings/12/checklists')).toBe(false);
});
