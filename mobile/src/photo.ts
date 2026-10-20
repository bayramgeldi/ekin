import { Platform } from "react-native";
import * as ImageManipulator from "expo-image-manipulator";
import * as ImagePicker from "expo-image-picker";

const MAX_SIDE = 1024;

/** Shrinks a photo to about 1,024 px on the long side and re-encodes it as JPEG: smaller to upload, and the location data in the original is dropped. */
async function prepare(uri: string, width: number, height: number) {
  const resize = width >= height ? { width: Math.min(width, MAX_SIDE) } : { height: Math.min(height, MAX_SIDE) };
  const out = await ImageManipulator.manipulateAsync(uri, [{ resize }], { compress: 0.7, format: ImageManipulator.SaveFormat.JPEG });
  return out.uri;
}

/**
 * Ask for permission, open the camera or the photo library and return a prepared photo (a local uri), or null if the person
 * cancelled. Throws an Error with a plain-language message when permission is refused.
 */
export async function pickPhoto(source: "camera" | "library"): Promise<string | null> {
  const permission = source === "camera" ? await ImagePicker.requestCameraPermissionsAsync() : await ImagePicker.requestMediaLibraryPermissionsAsync();
  if (!permission.granted && Platform.OS !== "web") {
    throw new Error(source === "camera" ? "Allow camera access in your phone settings to take a photo." : "Allow photo access in your phone settings to choose a photo.");
  }
  const options: ImagePicker.ImagePickerOptions = { mediaTypes: ["images"], quality: 1, allowsEditing: false };
  const picked = source === "camera" ? await ImagePicker.launchCameraAsync(options) : await ImagePicker.launchImageLibraryAsync(options);
  if (picked.canceled || !picked.assets[0]) return null;
  const asset = picked.assets[0];
  return prepare(asset.uri, asset.width, asset.height);
}

/** Builds the upload the way each platform's FormData expects: a Blob on the web, a {uri, name, type} descriptor on phones. */
export async function photoForm(uri: string, fields: Record<string, string | undefined> = {}) {
  const form = new FormData();
  if (Platform.OS === "web") form.append("photo", await (await fetch(uri)).blob(), "plant.jpg");
  else form.append("photo", { uri, name: "plant.jpg", type: "image/jpeg" } as unknown as Blob);
  for (const [key, value] of Object.entries(fields)) if (value && value.trim()) form.append(key, value.trim());
  return form;
}
