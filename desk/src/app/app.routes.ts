import type { Routes } from '@angular/router';
import { Wall } from './wall/wall';

export const routes: Routes = [
  { path: '', component: Wall, title: 'Hold the Page' },
  { path: 'page/:id', loadComponent: () => import('./proof/proof').then((file) => file.Proof), title: 'A page | Hold the Page' },
  { path: 'website', loadComponent: () => import('./website/website').then((file) => file.Website), title: 'The website | Hold the Page' },
  { path: 'website/:slug', loadComponent: () => import('./website/website').then((file) => file.Website), title: 'The website | Hold the Page' },
  { path: 'results', loadComponent: () => import('./results/results').then((file) => file.Results), title: 'Test results | Hold the Page' },
  { path: 'how', loadComponent: () => import('./how/how').then((file) => file.How), title: 'How it works | Hold the Page' },
  { path: '**', redirectTo: '' },
];
