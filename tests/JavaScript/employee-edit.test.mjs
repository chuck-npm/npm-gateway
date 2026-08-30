import test from 'node:test';
import assert from 'node:assert/strict';
import { initializeEmployeeEdit } from '../../public/assets/js/employee-edit.js';

const control = (value = '') => ({ value, disabled: false, hidden: false, listeners: {}, addEventListener(type, handler) { this.listeners[type] = handler; } });
const fixture = (classValue, titleValue) => {
  const employeeClass = control(classValue);
  const textTitle = control(titleValue);
  const managerTitle = control('Property Manager');
  managerTitle.options = [{ value: 'Property Manager' }, { value: 'Assistant Property Manager' }];
  const root = { querySelector(selector) { return ({ '#employee-class': employeeClass, '[data-job-title-text]': textTitle, '[data-job-title-manager]': managerTitle })[selector]; } };
  initializeEmployeeEdit(root);
  return { employeeClass, textTitle, managerTitle };
};

test('Manager uses the controlled title select and preserves its selection', () => {
  const fields = fixture('manager', 'Property Manager');
  assert.equal(fields.textTitle.disabled, true);
  assert.equal(fields.managerTitle.disabled, false);
  fields.managerTitle.value = 'Assistant Property Manager';
  fields.managerTitle.listeners.change();
  fields.employeeClass.value = 'corporate';
  fields.employeeClass.listeners.change();
  fields.employeeClass.value = 'manager';
  fields.employeeClass.listeners.change();
  assert.equal(fields.managerTitle.value, 'Assistant Property Manager');
});

test('Corporate and Maintenance use the free-text title control', () => {
  const fields = fixture('corporate', 'Controller');
  assert.equal(fields.textTitle.disabled, false);
  assert.equal(fields.managerTitle.disabled, true);
  fields.employeeClass.value = 'maintenance';
  fields.employeeClass.listeners.change();
  assert.equal(fields.textTitle.disabled, false);
  assert.equal(fields.textTitle.value, 'Controller');
});
