export function initializeEmployeeEdit(root = document) {
  const employeeClass = root.querySelector('#employee-class');
  const textTitle = root.querySelector('[data-job-title-text]');
  const managerTitle = root.querySelector('[data-job-title-manager]');
  if (!employeeClass || !textTitle || !managerTitle) return;

  let freeTextValue = textTitle.value;
  let managerValue = Array.from(managerTitle.options).some((option) => option.value === textTitle.value)
    ? textTitle.value
    : managerTitle.value;

  const synchronize = () => {
    const manager = employeeClass.value === 'manager';
    if (manager) {
      freeTextValue = textTitle.value;
      managerTitle.value = managerValue;
    } else {
      managerValue = managerTitle.value;
      textTitle.value = freeTextValue;
    }
    textTitle.disabled = manager;
    textTitle.hidden = manager;
    managerTitle.disabled = !manager;
    managerTitle.hidden = !manager;
  };

  managerTitle.addEventListener('change', () => { managerValue = managerTitle.value; });
  textTitle.addEventListener('input', () => { freeTextValue = textTitle.value; });
  employeeClass.addEventListener('change', synchronize);
  synchronize();
}

if (typeof document !== 'undefined') initializeEmployeeEdit();
