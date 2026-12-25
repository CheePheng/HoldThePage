import { afterNextRender, Component, computed, type ElementRef, inject, input, output, viewChild } from '@angular/core';
import { NonNullableFormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import type { Copy } from '../core/types';

/** The draft as a form. Saving sends it back to the check, like every other draft. */
@Component({
  selector: 'app-edit',
  imports: [ReactiveFormsModule],
  template: `
    <form [formGroup]="form()" (ngSubmit)="save()">
      <label>Title in Google <input #first formControlName="title" /></label>
      <label>Description in Google <textarea formControlName="description" rows="2"></textarea></label>
      <label>Headline <input formControlName="headline" /></label>
      <label>Opening <textarea formControlName="intro" rows="3"></textarea></label>
      <fieldset formArrayName="sections">
        <legend>Sections</legend>
        @for (section of form().controls.sections.controls; track section; let index = $index) {
          <div [formGroupName]="index">
            <label>Heading {{ index + 1 }} <input formControlName="heading" /></label>
            <label>Text {{ index + 1 }} <textarea formControlName="body" rows="4"></textarea></label>
          </div>
        }
      </fieldset>
      <fieldset formArrayName="questions">
        <legend>Questions</legend>
        @for (question of form().controls.questions.controls; track question; let index = $index) {
          <div [formGroupName]="index">
            <label>Question {{ index + 1 }} <input formControlName="question" /></label>
            <label>Answer {{ index + 1 }} <textarea formControlName="answer" rows="2"></textarea></label>
          </div>
        }
      </fieldset>
      @if (problem()) {
        <p class="problem" role="alert">{{ problem() }}</p>
      }
      <p class="buttons">
        <button type="submit" class="button main" [disabled]="form().invalid || isBusy()">Save and check it again</button>
        <button type="button" class="button" (click)="closed.emit()">Cancel</button>
      </p>
    </form>
  `,
  styles: `
    form,
    fieldset,
    fieldset div {
      display: grid;
      gap: 14px;
    }
    fieldset {
      margin: 0;
      padding: 14px 0 0;
      border: 0;
      border-top: 1px solid var(--line);
    }
    legend {
      padding: 0;
      font-weight: 750;
      float: left;
    }
    label {
      display: grid;
      gap: 4px;
      font-size: 14px;
      font-weight: 600;
    }
    input,
    textarea {
      width: 100%;
      min-height: 44px;
      padding: 9px 11px;
      border: 1.5px solid #8a9298;
      border-radius: 3px;
      background: #fff;
      font: 400 16px/1.4 var(--type);
      resize: vertical;
    }
    input.ng-invalid,
    textarea.ng-invalid {
      border-color: var(--red);
    }
    .problem {
      padding: 10px 12px;
      background: var(--red-wash);
    }
    .buttons {
      display: flex;
      flex-wrap: wrap;
      gap: 10px;
    }
  `,
})
export class Edit {
  readonly copy = input.required<Copy>();
  readonly isBusy = input(false);
  /** Why it couldn't be saved. The form stays open then, with everything that was typed. */
  readonly problem = input('');
  readonly saved = output<Copy>();
  readonly closed = output();

  private readonly build = inject(NonNullableFormBuilder);
  protected readonly form = computed(() => {
    const copy = this.copy();
    const text = (value: string, most: number) => this.build.control(value, [Validators.required, Validators.pattern(/\S/), Validators.maxLength(most)]);
    return this.build.group({
      title: text(copy.title, 120),
      description: text(copy.description, 300),
      headline: text(copy.headline, 160),
      intro: text(copy.intro, 2000),
      sections: this.build.array(copy.sections.map((one) => this.build.group({ heading: text(one.heading, 160), body: text(one.body, 3000) }))),
      questions: this.build.array(copy.questions.map((one) => this.build.group({ question: text(one.question, 300), answer: text(one.answer, 2000) }))),
    });
  });

  private readonly first = viewChild.required<ElementRef<HTMLElement>>('first');

  constructor() {
    // The button that opened the form is gone.
    afterNextRender(() => this.first().nativeElement.focus());
  }

  protected save(): void {
    if (this.form().valid) this.saved.emit(this.form().getRawValue());
  }
}
