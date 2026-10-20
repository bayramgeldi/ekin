import React from "react";
import { Text, View } from "react-native";
import { useApp } from "../AppContext";
import { Button, Choices, REMINDER_HOURS, hourLabel } from "../components";
import EventReminders from "../EventReminders";
import { notificationStatusText, syncReminders } from "../notifications";
import { s } from "../styles";
import WhySchedule from "../WhySchedule";
import { PlantIcon, plantIconKey } from "../plantIcons";

export default function CareScreen() {
  const app = useApp();
  return (
    <>
      <View style={s.card}>
        <Text style={s.sectionTitle}>Phone reminders</Text>
        <Text style={s.label}>Remind me at</Text>
        <Choices
          values={REMINDER_HOURS.map(hourLabel)}
          value={hourLabel(app.garden.user.reminder_hour ?? 9)}
          onChange={(v) => app.changeReminderHour(parseInt(v, 10))}
        />
        <Button
          secondary
          disabled={app.busy}
          title="Enable or refresh reminders"
          onPress={() =>
            app.run(async () => {
              app.setNotice(await syncReminders(app.garden, app.events));
            })
          }
        />
        <Text style={s.small}>{notificationStatusText}</Text>
      </View>
      {!app.tasks.length && !app.upkeep.length && <Text style={s.empty}>Add a plant to get your first care reminder.</Text>}
      {!!app.upkeep.length && (
        <>
          <Text style={s.sectionLabel}>Maintenance and weather</Text>
          <EventReminders events={app.upkeep} disabled={app.busy} onDone={app.markEventDone} onSnooze={app.snoozeEvent} />
        </>
      )}
      {!!app.tasks.length && <Text style={s.sectionLabel}>Soil checks</Text>}
      {app.tasks.map(({ task, plant }) => {
        const overdue = Date.parse(task.due_at) <= Date.now();
        return (
          <View style={s.card} key={task.id}>
            <View style={s.row}>
              <View style={{ flexDirection: "row", alignItems: "center", gap: 8, flex: 1 }}>
                <PlantIcon species={plant.species} iconKey={plantIconKey(plant)} size={28} />
                <Text style={s.sectionTitle}>{plant.name}</Text>
              </View>
              <Text style={overdue ? s.due : s.muted}>{overdue ? "Due now" : new Date(task.due_at).toLocaleDateString()}</Text>
            </View>
            <Text style={s.muted}>
              {plant.space.name} · {new Date(task.due_at).toLocaleString(undefined, { timeZone: plant.space.timezone })}
            </Text>
            <Text style={s.body}>{task.instruction}</Text>
            <Text style={s.label}>How does the soil feel?</Text>
            <View style={s.wrap}>
              <Button disabled={app.busy} title="Dry" onPress={() => app.completeTask(task.id, "dry")} />
              <Button disabled={app.busy} title="Damp" onPress={() => app.completeTask(task.id, "damp")} />
              <Button disabled={app.busy} title="Wet" onPress={() => app.completeTask(task.id, "wet")} />
              <Button secondary disabled={app.busy} title="Skip question" onPress={() => app.completeTask(task.id)} />
            </View>
            <Text style={s.small}>Your answer teaches Ekin how often this plant really needs checking.</Text>
            <WhySchedule plantId={plant.id} />
          </View>
        );
      })}
    </>
  );
}
